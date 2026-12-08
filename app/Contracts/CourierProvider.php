<?php

namespace App\Contracts;

use App\Models\Order;

/**
 * Extension point for courier integrations (TCS, Leopards, PostEx, Trax...).
 * Not implemented: needs courier API credentials and documentation. Until then staff enter the
 * courier name and tracking number manually on the order page.
 */
interface CourierProvider
{
    public function key(): string;

    /** Create a shipment / booking; return the tracking number. */
    public function book(Order $order): string;

    /** Return a normalised status string for a tracking number. */
    public function status(string $trackingNumber): string;
}
