<?php

namespace App\Contracts;

use App\Models\Order;

/**
 * Extension point for online payment providers (JazzCash, EasyPaisa, card gateways...).
 *
 * No gateway is implemented: that requires merchant credentials and the provider's current
 * API documentation. An implementation must (1) start a payment for an order and (2) verify
 * the provider's server-to-server callback / status query before calling
 * OrderService::verifyPayment(). Never mark an order paid from a browser redirect alone.
 */
interface PaymentGateway
{
    public function key(): string;

    /** Begin payment; return a redirect URL (or form payload) for the customer. */
    public function initiate(Order $order): string;

    /** Verify a provider callback payload. Return true only if the signature/status is confirmed paid. */
    public function verifyCallback(array $payload): bool;
}
