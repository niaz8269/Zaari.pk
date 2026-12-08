<?php

namespace App\Services;

use App\Jobs\SendCampaignMessage;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadCampaign;
use App\Models\LeadMessage;
use App\Models\Product;
use App\Services\WhatsApp\ManualSender;
use App\Services\WhatsApp\MetaCloudSender;
use App\Services\WhatsApp\WhatsAppSender;
use App\Support\Admin;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * New-arrival campaigns. Hard rules:
 *  - messages exist only for leads who agreed to marketing and have not opted out (checked at launch AND again at send time);
 *  - delivery is only ever recorded from the provider (a webhook), never assumed;
 *  - with no API configured nothing is sent by the system; staff send by hand and the log says "sent by hand".
 */
class CampaignService
{
    public const RANK = ['queued' => 0, 'sending' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3];

    public function __construct(protected LeadMatchingService $matching) {}

    public function sender(): WhatsAppSender
    {
        return config('whatsapp.provider') === 'meta' ? new MetaCloudSender : new ManualSender;
    }

    /** Variables in template order: first name, product, price, link. */
    public function variables(Lead $lead, Product $product): array
    {
        return [explode(' ', trim($lead->name))[0], $product->name, number_format((int) ($product->sale_price ?: $product->price)), route('product.show', $product->slug)];
    }

    public function render(array $vars): string
    {
        $text = config('whatsapp.template.preview');
        foreach ($vars as $i => $v) $text = str_replace('{{'.($i + 1).'}}', (string) $v, $text);

        return $text;
    }

    public function create(string $name, Product $product, ?int $userId): LeadCampaign
    {
        $matches = $this->matching->query($product);

        return LeadCampaign::create([
            'name' => $name, 'product_id' => $product->id, 'status' => 'draft', 'mode' => $this->sender()->automated() ? 'api' : 'manual',
            'template' => $this->sender()->automated() ? config('whatsapp.template.name') : null,
            'audience_total' => (clone $matches)->count(), 'audience_reached' => $this->matching->reach($matches)->count(), 'created_by' => $userId,
        ]);
    }

    /** @throws \DomainException with a message safe to show staff */
    public function launch(LeadCampaign $campaign, ?int $userId): LeadCampaign
    {
        $sender = $this->sender();
        $delays = [];

        $campaign = DB::transaction(function () use ($campaign, $userId, $sender, &$delays) {
            $c = LeadCampaign::whereKey($campaign->id)->lockForUpdate()->firstOrFail();
            if ($c->status !== 'draft') throw new \DomainException('This campaign has already been started.');
            $product = $c->product;
            if (! $product || $product->trashed() || $product->status !== 'active') throw new \DomainException('The product must be active on the shop before it can be announced.');

            $matches = $this->matching->query($product);
            $ids = $this->matching->reach($matches)->pluck('id');
            if ($ids->isEmpty()) throw new \DomainException('No customers who agreed to marketing match this product.');

            if ($sender->automated()) {
                if (config('queue.default') === 'sync') throw new \DomainException('Automatic sending needs a queue worker (QUEUE_CONNECTION is "sync"). Set up the queue first, or switch WhatsApp to manual mode.');
                $today = LeadMessage::where('provider', 'meta')->where('created_at', '>=', now()->startOfDay())->count();
                if ($today + $ids->count() > config('whatsapp.daily_cap')) throw new \DomainException('This would exceed the daily sending limit of '.config('whatsapp.daily_cap').' messages ('.$today.' already queued today).');
            }

            $now = now(); $mode = $sender->automated() ? 'api' : 'manual'; $step = max(1, (int) config('whatsapp.seconds_between_messages'));
            foreach (Lead::whereIn('id', $ids)->get() as $i => $lead) {
                $m = LeadMessage::create([
                    'lead_campaign_id' => $c->id, 'lead_id' => $lead->id, 'channel' => 'whatsapp', 'provider' => $mode === 'api' ? 'meta' : 'manual',
                    'status' => $mode === 'api' ? 'queued' : 'manual_pending', 'body' => $this->render($this->variables($lead, $product)),
                ]);
                if ($mode === 'api') $delays[$m->id] = $i * $step;
                LeadActivity::create(['lead_id' => $lead->id, 'user_id' => $userId, 'type' => 'campaign', 'summary' => 'Included in campaign: '.$c->name, 'meta' => ['campaign_id' => $c->id, 'mode' => $mode], 'created_at' => $now]);
            }
            $c->update(['mode' => $mode, 'template' => $mode === 'api' ? config('whatsapp.template.name') : null, 'status' => $mode === 'api' ? 'sending' : 'ready',
                'audience_total' => (clone $matches)->count(), 'audience_reached' => $ids->count(), 'launched_at' => $now]);
            Admin::log('lead_campaign_launched', $c, $c->name.': '.$ids->count().' message(s), '.$mode);

            return $c->fresh();
        });

        foreach ($delays as $id => $seconds) SendCampaignMessage::dispatch($id)->delay(now()->addSeconds($seconds));

        return $campaign;
    }

    /** One automated message. Returns 'done' or 'retry'. Consent is checked again here, right before sending. */
    public function sendOne(int $messageId): string
    {
        if (! LeadMessage::whereKey($messageId)->where('status', 'queued')->update(['status' => 'sending'])) return 'done';   // already handled elsewhere
        $m = LeadMessage::with(['lead', 'campaign.product'])->findOrFail($messageId);
        $lead = $m->lead; $c = $m->campaign;

        $skip = match (true) {
            $c->status === 'cancelled' => 'Campaign was cancelled before this was sent',
            ! $lead || ! $lead->canReceiveMarketing() => 'Customer withdrew consent or opted out before sending',
            ! $c->product || $c->product->trashed() || $c->product->status !== 'active' => 'Product is no longer on sale',
            ! $c->product->variants()->where('is_active', true)->where('stock', '>', 0)->exists() => 'Product is no longer in stock',
            default => null,
        };
        if ($skip) { $m->update(['status' => 'skipped', 'skip_reason' => $skip]); $this->finishIfDone($c); return 'done'; }

        $m->increment('attempts');
        $r = $this->sender()->send($lead, $this->variables($lead, $c->product));
        if ($r->ok) {
            $m->update(['status' => 'sent', 'provider_message_id' => $r->messageId, 'sent_at' => now(), 'error' => null]);
            $this->touchLead($lead, 'Campaign message accepted by WhatsApp: '.$c->name);
        } elseif ($r->retryable && $m->attempts < 3) {
            $m->update(['status' => 'queued', 'error' => $r->error]);

            return 'retry';
        } else {
            $m->update(['status' => 'failed', 'error' => $r->error]);
        }
        $this->finishIfDone($c);

        return 'done';
    }

    /** Staff opened the chat and sent it themselves. Recorded as sent by hand, never as delivered. */
    public function markManualSent(LeadMessage $m, ?int $userId): void
    {
        if ($m->status !== 'manual_pending') throw new \DomainException('This message is not waiting to be sent by hand.');
        if (! $m->lead->canReceiveMarketing()) {
            $m->update(['status' => 'skipped', 'skip_reason' => 'Customer withdrew consent or opted out before sending']);
            $this->finishIfDone($m->campaign);
            throw new \DomainException('This customer has opted out since the campaign started, so the message was not marked as sent. Do not send it.');
        }
        $m->update(['status' => 'manual_sent', 'sent_at' => now(), 'sent_by' => $userId]);
        $this->touchLead($m->lead, 'Campaign message sent by hand: '.$m->campaign->name, $userId);
        $this->finishIfDone($m->campaign);
    }

    public function skipManual(LeadMessage $m): void
    {
        if ($m->status === 'manual_pending') { $m->update(['status' => 'skipped', 'skip_reason' => 'Skipped by staff']); $this->finishIfDone($m->campaign); }
    }

    public function cancel(LeadCampaign $c): void
    {
        if (in_array($c->status, ['completed', 'cancelled'], true)) throw new \DomainException('This campaign is already finished.');
        $c->update(['status' => 'cancelled', 'completed_at' => now()]);
        $c->messages()->whereIn('status', ['queued', 'manual_pending'])->update(['status' => 'skipped', 'skip_reason' => 'Campaign was cancelled before this was sent']);
        Admin::log('lead_campaign_cancelled', $c, $c->name);
    }

    /** From the provider's webhook: the only way a message becomes delivered/read. Never moves backwards. */
    public function applyStatus(string $providerId, string $status, ?Carbon $at = null, ?string $error = null): ?LeadMessage
    {
        $m = LeadMessage::where('provider_message_id', $providerId)->first();
        if (! $m) return null;
        $at ??= now();
        if ($status === 'failed') {
            if (! in_array($m->status, ['delivered', 'read'], true)) $m->update(['status' => 'failed', 'error' => $error ?: 'Delivery failed']);
        } elseif (isset(self::RANK[$status]) && self::RANK[$status] > (self::RANK[$m->status] ?? -1)) {
            $m->update(['status' => $status] + ($status === 'sent' ? ['sent_at' => $m->sent_at ?? $at] : []) + ($status === 'delivered' ? ['delivered_at' => $at, 'sent_at' => $m->sent_at ?? $at] : []) + ($status === 'read' ? ['read_at' => $at, 'delivered_at' => $m->delivered_at ?? $at, 'sent_at' => $m->sent_at ?? $at] : []));
        }

        return $m->fresh();
    }

    public function finishIfDone(LeadCampaign $c): void
    {
        $c = $c->fresh();
        if (in_array($c->status, ['completed', 'cancelled'], true)) return;
        if (! $c->messages()->whereIn('status', ['queued', 'sending', 'manual_pending'])->exists()) $c->update(['status' => 'completed', 'completed_at' => now()]);
    }

    protected function touchLead(Lead $lead, string $summary, ?int $userId = null): void
    {
        $lead->update(['last_contacted_at' => now()]);
        LeadActivity::create(['lead_id' => $lead->id, 'user_id' => $userId, 'type' => 'contacted', 'summary' => $summary, 'created_at' => now()]);
    }

    public function stats(LeadCampaign $c): array
    {
        $by = $c->messages()->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status')->all();
        $get = fn (string ...$s) => array_sum(array_map(fn ($k) => $by[$k] ?? 0, $s));

        return ['total' => array_sum($by), 'queued' => $get('queued', 'sending'), 'sent' => $get('sent', 'delivered', 'read', 'manual_sent'), 'delivered' => $get('delivered', 'read'), 'read' => $get('read'),
            'failed' => $get('failed'), 'skipped' => $get('skipped'), 'manual_pending' => $get('manual_pending'), 'manual_sent' => $get('manual_sent')];
    }
}
