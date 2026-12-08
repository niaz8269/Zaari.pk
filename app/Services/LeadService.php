<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Captures and updates leads. One lead per phone number; every submission is kept. */
class LeadService
{
    /**
     * @param array $d name, phone_e164, country, gender, size_uk, categories[], brands[], budget_band, marketing_consent, source?, landing_page?, utm_*?
     * @param array $meta ip, user_agent
     * @return array{0: Lead, 1: bool} the lead and whether it was newly created
     */
    public function capture(array $d, array $meta = []): array
    {
        return DB::transaction(function () use ($d, $meta) {
            $now = now();
            $ipHash = isset($meta['ip']) ? hash('sha256', $meta['ip'].config('app.key')) : null;
            $marketing = ! empty($d['marketing_consent']);

            $lead = Lead::withTrashed()->where('phone_e164', $d['phone_e164'])->lockForUpdate()->first();
            $created = ! $lead;

            if ($created) {
                $lead = Lead::create([
                    'name' => $d['name'], 'phone_e164' => $d['phone_e164'], 'country_code' => $d['country'] ?? null,
                    'status' => 'new', 'source' => $d['source'] ?? 'website_popup', 'landing_page' => $d['landing_page'] ?? null,
                    'utm_source' => $d['utm_source'] ?? null, 'utm_medium' => $d['utm_medium'] ?? null, 'utm_campaign' => $d['utm_campaign'] ?? null,
                    'first_seen_at' => $now, 'opt_out_token' => Str::random(32),
                ]);
                $lead->forceFill(['lead_code' => 'LD-'.str_pad((string) $lead->id, 6, '0', STR_PAD_LEFT)])->save();
            } elseif ($lead->trashed()) {
                $lead->restore();
            }

            // Latest stated preferences win; first-touch source/campaign are never overwritten.
            $lead->fill([
                'name' => $d['name'], 'country_code' => $d['country'] ?? $lead->country_code, 'gender' => $d['gender'] ?? null,
                'size_uk' => $d['size_uk'] ?? null, 'budget_band' => $d['budget_band'] ?? null, 'last_submission_at' => $now,
                'contact_consent_at' => $lead->contact_consent_at ?? $now,
            ]);

            // Consent only ever moves forward on an explicit tick. Not ticking never withdraws it, and never re-grants it.
            if ($marketing && ! $lead->canReceiveMarketing()) {
                $lead->fill(['marketing_consent' => true, 'marketing_consent_at' => $now, 'opted_out_at' => null, 'consent_version' => config('leads.consent_version'), 'consent_ip_hash' => $ipHash]);
                $this->log($lead, 'consent', 'Agreed to WhatsApp updates ('.config('leads.consent_version').')');
            }
            if (! $created && $lead->status === 'inactive') $lead->status = 'new';
            $lead->save();

            $this->syncList($lead, 'categories', $d['categories'] ?? []);
            $this->syncList($lead, 'brands', $d['brands'] ?? []);
            $this->linkUser($lead);

            $lead->submissions()->create([
                'payload' => collect($d)->except(['phone_e164'])->all() + ['phone' => Phone::mask($lead->phone_e164)],
                'page' => $d['landing_page'] ?? null, 'source' => $d['source'] ?? 'website_popup', 'utm_campaign' => $d['utm_campaign'] ?? null,
                'marketing_consent' => $marketing, 'ip_hash' => $ipHash, 'user_agent' => isset($meta['user_agent']) ? Str::limit($meta['user_agent'], 250, '') : null, 'created_at' => $now,
            ]);
            $this->log($lead, $created ? 'submitted' : 'resubmitted', $created ? 'Joined through the website form' : 'Submitted the form again; preferences updated');

            return [$lead->fresh(['categories', 'brands']), $created];
        });
    }

    /** Link to a registered account only when the phone number matches exactly. */
    public function linkUser(Lead $lead): void
    {
        if ($lead->user_id) return;
        $local = Phone::local($lead->phone_e164);
        if (! $local) return;
        $users = User::where('phone', $local)->limit(2)->get();
        if ($users->count() !== 1) return; // none, or ambiguous: never guess
        $lead->update(['user_id' => $users->first()->id]);
        $this->log($lead, 'linked', 'Linked to account '.$users->first()->email);
    }

    public function log(Lead $lead, string $type, string $summary, array $meta = [], ?int $userId = null): LeadActivity
    {
        return $lead->activities()->create(['user_id' => $userId ?? auth()->id(), 'type' => $type, 'summary' => Str::limit($summary, 250, ''), 'meta' => $meta ?: null, 'created_at' => now()]);
    }

    /** Replace a lead's rows with exactly the given keys. */
    protected function syncList(Lead $lead, string $relation, array $values): void
    {
        $values = array_values(array_unique(array_filter($values)));
        $lead->$relation()->whereNotIn('key', $values)->delete();
        $have = $lead->$relation()->pluck('key')->all();   // fresh query: the delete above must not leak its constraint
        foreach (array_diff($values, $have) as $v) $lead->$relation()->create(['key' => $v]);
    }
}
