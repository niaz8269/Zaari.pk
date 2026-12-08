<?php

namespace App\Services\WhatsApp;

use App\Models\Lead;

interface WhatsAppSender
{
    /** True only when messages really leave the system on their own. */
    public function automated(): bool;

    /** Why automated sending cannot be used right now (null when it can). */
    public function problem(): ?string;

    /** @param array<int,string> $variables template body variables in order */
    public function send(Lead $lead, array $variables): SendResult;
}
