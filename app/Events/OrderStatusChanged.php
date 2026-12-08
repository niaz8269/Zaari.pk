<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Fired after an order's status changed (and the change is committed). */
class OrderStatusChanged
{
    use Dispatchable, SerializesModels;

    public function __construct(public Order $order, public string $from, public string $to) {}
}
