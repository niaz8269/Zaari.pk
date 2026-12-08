<?php

namespace App\Http\Requests;

use App\Support\Phone;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;

class StoreLeadRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120', 'regex:/^[\p{L}\p{M}\s\'’.\-]+$/u'],
            'country' => ['required', Rule::in(array_keys(config('leads.countries')))],
            'phone' => ['required', 'string', 'max:30'],
            'gender' => ['nullable', Rule::in(array_keys(config('leads.genders')))],
            'size_uk' => ['required', Rule::in(array_merge(config('leads.uk_sizes'), ['other']))],
            'categories' => ['nullable', 'array', 'max:8'],
            'categories.*' => [Rule::in(array_keys(config('leads.categories')))],
            'brands' => ['nullable', 'array', 'max:11'],
            'brands.*' => [Rule::in(array_keys(config('leads.brands')))],
            'budget_band' => ['nullable', Rule::in(array_keys(config('leads.budgets')))],
            'contact_consent' => ['accepted'],
            'marketing_consent' => ['nullable', 'boolean'],
            'landing_page' => ['nullable', 'string', 'max:255'],
            'utm_source' => ['nullable', 'string', 'max:80'], 'utm_medium' => ['nullable', 'string', 'max:80'], 'utm_campaign' => ['nullable', 'string', 'max:120'],
            'website' => ['nullable', 'string'],  // honeypot
            'ft' => ['nullable', 'string', 'max:600'],       // signed form-open time
        ];
    }

    public function messages(): array
    {
        return [
            'name.regex' => 'Please enter your name using letters only.',
            'size_uk.required' => 'Please choose your usual shoe size.',
            'contact_consent.accepted' => 'Please tick the box so we can reply to you about your enquiry.',
        ];
    }

    public function withValidator(Validator $v): void
    {
        $v->after(function (Validator $v) {
            if ($v->errors()->has('phone') || $v->errors()->has('country')) return;
            if (! Phone::e164($this->input('phone'), $this->input('country', 'PK'))) {
                $v->errors()->add('phone', 'Enter a valid WhatsApp number, e.g. 0300 1234567.');
            }
        });
    }

    /** Honeypot filled, or form submitted impossibly fast / with a missing or tampered timestamp. */
    public function looksLikeSpam(): bool
    {
        if (filled($this->input('website'))) return true;
        try { $opened = (int) Crypt::decryptString((string) $this->input('ft')); } catch (\Throwable) { return true; }
        $age = time() - $opened;

        return $age < config('leads.popup.min_fill_seconds') || $age > 86400 * 2;
    }

    public function leadData(): array
    {
        $v = $this->validated();

        return [
            'name' => trim(preg_replace('/\s+/', ' ', $v['name'])),
            'phone_e164' => Phone::e164($v['phone'], $v['country']),
            'country' => $v['country'], 'gender' => $v['gender'] ?? null, 'size_uk' => $v['size_uk'],
            'categories' => $v['categories'] ?? [], 'brands' => $v['brands'] ?? [], 'budget_band' => $v['budget_band'] ?? null,
            'marketing_consent' => (bool) ($v['marketing_consent'] ?? false),
            'landing_page' => isset($v['landing_page']) ? parse_url($v['landing_page'], PHP_URL_PATH) ?: '/' : '/',
            'utm_source' => $v['utm_source'] ?? null, 'utm_medium' => $v['utm_medium'] ?? null, 'utm_campaign' => $v['utm_campaign'] ?? null,
            'source' => $v['utm_source'] ?? 'website_popup',
        ];
    }
}
