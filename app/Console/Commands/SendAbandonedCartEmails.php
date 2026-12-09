<?php

namespace App\Console\Commands;

use App\Mail\AbandonedCartMail;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendAbandonedCartEmails extends Command
{
    /** Idle at least this long, at most this long, and only one reminder per cart. */
    public const MIN_HOURS = 6;
    public const MAX_DAYS = 3;

    protected $signature = 'zaari:abandoned-carts {--dry : List who would be emailed without sending}';

    protected $description = 'Email one reminder to signed-in customers who opted in to marketing and left in-stock items in their bag. Off unless enabled in Admin > Settings.';

    public function handle(): int
    {
        if (! setting('abandoned_cart_email') && ! $this->option('dry')) {
            $this->info('Abandoned-cart emails are switched off in Settings.');

            return self::SUCCESS;
        }

        $sent = 0;
        $carts = Cart::with(['user', 'items'])->whereNotNull('user_id')->whereNull('recovery_sent_at')
            ->whereBetween('last_activity_at', [now()->subDays(self::MAX_DAYS), now()->subHours(self::MIN_HOURS)])->whereHas('items')->get();

        foreach ($carts as $cart) {
            $u = $cart->user;
            if (! $u || ! $u->is_active || ! $u->marketing_consent || ! filter_var($u->email, FILTER_VALIDATE_EMAIL)) continue;
            if (Order::where('user_id', $u->id)->where('created_at', '>=', $cart->last_activity_at)->exists()) continue;   // they came back and bought

            $lines = $cart->items->filter(fn ($i) => $i->variant && $i->variant->is_active && $i->variant->stock > 0 && $i->variant->product && $i->variant->product->status === 'active')->take(4)->values();
            if ($lines->isEmpty()) continue;                                                                               // nothing left to come back for

            if ($this->option('dry')) {
                $this->line("Would email {$u->email}: {$lines->count()} item(s)");
                continue;
            }
            try {
                Mail::to($u->email)->send(new AbandonedCartMail($cart, $lines));
                $cart->forceFill(['recovery_sent_at' => now()])->save();
                $sent++;
            } catch (\Throwable $e) {
                Log::warning('abandoned-cart email failed for cart '.$cart->id.': '.$e->getMessage());   // tried again next hour
            }
        }
        $this->info($this->option('dry') ? 'Dry run finished.' : "Sent {$sent} reminder(s).");

        return self::SUCCESS;
    }
}
