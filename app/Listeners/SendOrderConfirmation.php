<?php

namespace App\Listeners;

use App\Events\OrderPlaced;
use App\Mail\OrderPlacedMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Mail;

/** Queued: runs on the queue worker when one is configured, immediately otherwise. A mail failure never affects the order. */
class SendOrderConfirmation implements ShouldQueue
{
    public int $tries = 3;

    public function handle(OrderPlaced $event): void
    {
        $order = $event->order;
        if (! $order->email) return;

        Mail::to($order->email)->send(new OrderPlacedMail($order->fresh('items')));
    }

    public function failed(OrderPlaced $event, \Throwable $e): void
    {
        report($e);
    }
}
