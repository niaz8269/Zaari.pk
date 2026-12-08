<?php

namespace App\Services\WhatsApp;

class SendResult
{
    public function __construct(public bool $ok, public ?string $messageId = null, public ?string $error = null, public bool $retryable = false) {}
}
