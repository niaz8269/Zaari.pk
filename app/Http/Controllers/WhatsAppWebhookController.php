<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Services\CampaignService;
use App\Services\LeadService;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Meta calls this with delivery receipts and customer replies. Only correctly signed requests are accepted. */
class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request)
    {
        $token = config('whatsapp.verify_token');
        if ($token && $request->query('hub_mode') === 'subscribe' && hash_equals($token, (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200)->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    public function receive(Request $request, CampaignService $campaigns, LeadService $leads)
    {
        $secret = config('whatsapp.app_secret');
        $sig = (string) $request->header('X-Hub-Signature-256');
        if (! $secret || ! hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), $sig)) return response('Invalid signature', 403);

        foreach ((array) $request->input('entry', []) as $entry) foreach ((array) ($entry['changes'] ?? []) as $change) {
            $v = $change['value'] ?? [];
            foreach ((array) ($v['statuses'] ?? []) as $s) {
                $at = isset($s['timestamp']) ? Carbon::createFromTimestamp((int) $s['timestamp']) : null;
                $campaigns->applyStatus((string) ($s['id'] ?? ''), (string) ($s['status'] ?? ''), $at, $s['errors'][0]['title'] ?? null);
            }
            foreach ((array) ($v['messages'] ?? []) as $msg) {
                // A reply of STOP (or similar) is an opt-out, honoured immediately.
                if (($msg['type'] ?? '') === 'text' && preg_match('/^\s*(stop|unsubscribe|opt[\s-]?out|cancel)\s*[.!]*\s*$/i', (string) ($msg['text']['body'] ?? ''))) {
                    $lead = Lead::where('phone_e164', '+'.preg_replace('/\D/', '', (string) ($msg['from'] ?? '')))->first();
                    if ($lead && ! $lead->opted_out_at) {
                        $lead->update(['marketing_consent' => false, 'opted_out_at' => now()]);
                        $leads->log($lead, 'opt_out', 'Opted out by replying STOP on WhatsApp', [], null);
                        $lead->messages()->whereIn('status', ['queued', 'manual_pending'])->update(['status' => 'skipped', 'skip_reason' => 'Customer opted out before sending']);
                    }
                }
            }
        }

        return response('ok', 200);
    }
}
