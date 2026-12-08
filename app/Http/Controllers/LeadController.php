<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLeadRequest;
use App\Models\Lead;
use App\Services\LeadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class LeadController extends Controller
{
    public function store(StoreLeadRequest $request, LeadService $leads)
    {
        // Bots get a normal-looking answer and nothing is stored.
        if ($request->looksLikeSpam()) return $this->thanks();

        $data = $request->leadData();
        $key = 'lead-phone:'.sha1($data['phone_e164']);
        if (RateLimiter::tooManyAttempts($key, 5)) return response()->json(['message' => 'Too many attempts for this number. Please try again later.'], 429);
        RateLimiter::hit($key, 3600);

        $leads->capture($data, ['ip' => $request->ip(), 'user_agent' => $request->userAgent()]);

        return $this->thanks();
    }

    /** Public opt-out link: stops promotional messages for good. Contact about an open enquiry is unaffected. */
    public function optOut(string $token)
    {
        $lead = Lead::where('opt_out_token', $token)->firstOrFail();
        if (! $lead->opted_out_at) {
            $lead->update(['marketing_consent' => false, 'opted_out_at' => now()]);
            app(LeadService::class)->log($lead, 'opt_out', 'Opted out of WhatsApp updates using the unsubscribe link', [], null);
        }

        return view('pages.lead-opted-out');
    }

    protected function thanks()
    {
        return response()->json(['message' => 'Thank you for joining ZAARI.'])->cookie('zaari_lead', '1', 60 * 24 * 365, '/', null, request()->secure(), false, false, 'Lax');
    }
}
