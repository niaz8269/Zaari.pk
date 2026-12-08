<?php

namespace App\Services\WhatsApp;

use App\Models\Lead;
use App\Support\Phone;
use Illuminate\Support\Facades\Http;

/** Meta WhatsApp Cloud API, template messages only. "Accepted by Meta" is recorded as sent, never as delivered. */
class MetaCloudSender implements WhatsAppSender
{
    public function automated(): bool { return $this->problem() === null; }

    public function problem(): ?string
    {
        foreach (['token' => 'WHATSAPP_TOKEN', 'phone_number_id' => 'WHATSAPP_PHONE_NUMBER_ID', 'app_secret' => 'WHATSAPP_APP_SECRET'] as $k => $env) {
            if (! config("whatsapp.$k")) return "$env is not set.";
        }
        if (! config('whatsapp.template.name')) return 'WHATSAPP_TEMPLATE_NEW_ARRIVAL (an approved template name) is not set.';

        return null;
    }

    public function send(Lead $lead, array $variables): SendResult
    {
        if ($p = $this->problem()) return new SendResult(false, null, $p);

        $url = 'https://graph.facebook.com/'.config('whatsapp.api_version').'/'.config('whatsapp.phone_number_id').'/messages';
        try {
            $res = Http::withToken(config('whatsapp.token'))->timeout(20)->acceptJson()->post($url, [
                'messaging_product' => 'whatsapp', 'to' => Phone::wa($lead->phone_e164), 'type' => 'template',
                'template' => ['name' => config('whatsapp.template.name'), 'language' => ['code' => config('whatsapp.template.language')],
                    'components' => [['type' => 'body', 'parameters' => array_map(fn ($v) => ['type' => 'text', 'text' => (string) $v], $variables)]]],
            ]);
        } catch (\Throwable $e) {
            return new SendResult(false, null, 'Network error: '.$e->getMessage(), true);
        }

        $id = $res->json('messages.0.id');
        if ($res->successful() && $id) return new SendResult(true, $id);

        $msg = $res->json('error.message') ?: ('HTTP '.$res->status());

        return new SendResult(false, null, mb_substr($msg, 0, 400), $res->status() >= 500 || $res->status() === 429);
    }
}
