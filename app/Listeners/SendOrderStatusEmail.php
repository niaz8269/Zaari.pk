<?php

namespace App\Listeners;

use App\Events\OrderStatusChanged;
use App\Mail\OrderStatusMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Mail;

/** Customers are emailed when their order ships, is delivered or is cancelled (not for internal steps). */
class SendOrderStatusEmail implements ShouldQueue
{
    public int $tries = 3;

    public function handle(OrderStatusChanged $event): void
    {
        $order = $event->order;
        if (! $order->email || ! in_array($event->to, ['shipped', 'delivered', 'cancelled'], true)) return;

        Mail::to($order->email)->send(new OrderStatusMail($order));
    }

    public function failed(OrderStatusChanged $event, \Throwable $e): void
    {
        report($e);
    }
}
