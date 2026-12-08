<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\Order;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;

/**
 * Connects leads to real orders. A purchase counts for a lead only when:
 *  - the order belongs to the lead's linked account, or its customer phone equals the lead's WhatsApp number, and
 *  - it was placed after the lead signed up, and
 *  - it was not cancelled or returned.
 * Anything weaker is not attributed.
 */
class LeadConversionService
{
    public const NOT_COUNTED = ['cancelled', 'returned'];

    public function __construct(protected LeadService $leads) {}

    /** Orders that count for this lead. */
    public function orders(Lead $lead): Builder
    {
        $local = Phone::local($lead->phone_e164);

        return Order::query()
            ->where('created_at', '>=', $lead->created_at)
            ->whereNotIn('status', self::NOT_COUNTED)
            ->where(function ($w) use ($lead, $local) {
                $w->whereRaw('1 = 0');
                if ($lead->user_id) $w->orWhere('user_id', $lead->user_id);
                if ($local) $w->orWhere('phone', $local);
            });
    }

    /** Recompute one lead's conversion from the orders as they are now. */
    public function refresh(Lead $lead): Lead
    {
        $this->leads->linkUser($lead);
        $lead->refresh();
        $first = $this->orders($lead)->orderBy('id')->first();

        if ($first) {
            $basis = $lead->user_id && $first->user_id === $lead->user_id ? 'account' : 'phone';
            $newly = ! $lead->first_order_id;
            $lead->forceFill(['first_order_id' => $first->id, 'conversion_basis' => $basis, 'converted_at' => $first->created_at]);
            if ($lead->status !== 'converted') $lead->status = 'converted';
            $lead->save();
            if ($newly) $this->leads->log($lead, 'converted', 'First purchase: order '.$first->number.' (matched by '.($basis === 'account' ? 'account' : 'phone number').')', ['order_id' => $first->id, 'basis' => $basis], null);
        } elseif ($lead->conversion_basis) {
            // The only counted order was cancelled or returned: undo what we recorded automatically.
            $lead->forceFill(['first_order_id' => null, 'conversion_basis' => null, 'converted_at' => null]);
            if ($lead->status === 'converted') $lead->status = 'interested';
            $lead->save();
            $this->leads->log($lead, 'converted', 'Conversion removed: no counted order remains (cancelled or returned)', [], null);
        }

        return $lead;
    }

    public function forOrder(Order $order): void
    {
        $local = $order->phone;
        $e164 = preg_match('/^03\d{9}$/', (string) $local) ? '+92'.substr($local, 1) : null;
        $leads = Lead::query()->where(function ($w) use ($order, $e164) {
            $w->whereRaw('1 = 0');
            if ($order->user_id) $w->orWhere('user_id', $order->user_id);
            if ($e164) $w->orWhere('phone_e164', $e164);
        })->get();
        foreach ($leads as $lead) $this->refresh($lead);
    }

    /** After registering or changing a phone number on an account. */
    public function forUser(User $user): void
    {
        $e164 = preg_match('/^03\d{9}$/', (string) $user->phone) ? '+92'.substr($user->phone, 1) : null;
        $leads = Lead::query()->where(function ($w) use ($user, $e164) {
            $w->where('user_id', $user->id);
            if ($e164) $w->orWhere('phone_e164', $e164);
        })->get();
        foreach ($leads as $lead) $this->refresh($lead);
    }

    /** Figures for one lead's profile. */
    public function stats(Lead $lead): array
    {
        $q = $this->orders($lead);

        return ['orders' => (clone $q)->count(), 'spend' => (int) (clone $q)->sum('total'), 'first' => $lead->first_order_id ? Order::find($lead->first_order_id) : null,
            'days' => $lead->converted_at ? (int) $lead->created_at->diffInDays($lead->converted_at) : null];
    }
}
