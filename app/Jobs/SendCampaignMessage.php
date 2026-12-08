<?php

namespace App\Jobs;

use App\Services\CampaignService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendCampaignMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(public int $messageId) {}

    public function handle(CampaignService $campaigns): void
    {
        if ($campaigns->sendOne($this->messageId) === 'retry') $this->release(120);
    }
}
