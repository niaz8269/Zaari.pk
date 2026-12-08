<?php

namespace App\Services\WhatsApp;

use App\Models\Lead;

/** No API configured: nothing is sent by the system. Staff open WhatsApp themselves. */
class ManualSender implements WhatsAppSender
{
    public function automated(): bool { return false; }

    public function problem(): ?string { return 'No WhatsApp API is configured, so messages are sent by hand.'; }

    public function send(Lead $lead, array $variables): SendResult
    {
        return new SendResult(false, null, 'Manual mode: the system does not send messages.');
    }
}
