<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Admin;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    /** group => [key => [label, type, help]] */
    public static function schema(): array
    {
        return [
            'Store' => [
                'store_name' => ['Store name', 'text'], 'store_tagline' => ['Tagline', 'text'],
                'announcement' => ['Announcement bar text (empty to hide)', 'text'],
                'phone' => ['Phone / WhatsApp display number', 'text'], 'whatsapp_number' => ['WhatsApp number (digits with country code, e.g. 923001234567)', 'text'],
                'address' => ['Business address', 'text'],
                'store_email' => ['General email', 'text'], 'support_email' => ['Support email', 'text'], 'sales_email' => ['Sales email', 'text'], 'contact_email' => ['Contact email', 'text'], 'noreply_email' => ['No-reply sender', 'text'],
            ],
            'Orders & stock' => [
                'stock_deduct_on' => ['Deduct stock when', 'select', ['placement' => 'Order is placed (recommended)', 'confirmation' => 'Order is confirmed by staff']],
                'low_stock_threshold' => ['Default low-stock threshold for new variants', 'number'],
                'return_window_days' => ['Return / exchange window (days after delivery)', 'number'],
                'returns_enabled' => ['Enable returns & exchanges', 'checkbox'],
            ],
            'Shipping & tax' => [
                'default_shipping_rate' => ['Fallback shipping charge (Rs.) when no zone matches', 'number'],
                'free_shipping_over' => ['Fallback free-shipping threshold (Rs., 0 = never)', 'number'],
                'tax_rate' => ['Tax rate % (prices are tax-inclusive; informational)', 'number'],
            ],
            'Payments' => [
                'cod_enabled' => ['Cash on Delivery enabled', 'checkbox'], 'cod_fee' => ['COD handling fee (Rs.)', 'number'],
                'bank_transfer_enabled' => ['Bank transfer enabled', 'checkbox'],
                'bank_name' => ['Bank name', 'text'], 'bank_account_title' => ['Account title', 'text'], 'bank_account_number' => ['Account number / IBAN', 'text'],
            ],
            'Brand story (homepage)' => [
                'brand_story_title' => ['Heading', 'text'], 'brand_story_body' => ['Text', 'textarea'],
                'brand_story_image' => ['Photo (JPG, PNG or WebP; leave empty to keep the current one)', 'image'],
            ],
            'Customer emails' => [
                'abandoned_cart_email' => ['Send one "you left something in your bag" email (only to signed-in customers who agreed to marketing email, 6 hours to 3 days after leaving; needs the host cron job)', 'checkbox'],
            ],
            'Social & integrations' => [
                'instagram_url' => ['Instagram URL', 'text'], 'facebook_url' => ['Facebook URL', 'text'], 'tiktok_url' => ['TikTok URL', 'text'],
                'ga4_id' => ['Google Analytics 4 ID (G-XXXXXXX)', 'text'], 'meta_pixel_id' => ['Meta Pixel ID', 'text'], 'gsc_verification' => ['Google Search Console verification code', 'text'],
            ],
        ];
    }

    public function edit()
    {
        return view('admin.settings', ['schema' => self::schema()]);
    }

    /** Validation rules built from the schema so every field is checked on the server. */
    protected function rules(): array
    {
        $rules = [];
        foreach (self::schema() as $fields) {
            foreach ($fields as $key => $def) {
                $rules[$key] = match (true) {
                    $def[1] === 'checkbox' => ['nullable', 'boolean'],
                    $def[1] === 'select' => ['nullable', Rule::in(array_keys($def[2]))],
                    $def[1] === 'number' => ['nullable', 'integer', 'min:0', 'max:10000000'],
                    $def[1] === 'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
                    str_ends_with($key, '_email') => ['nullable', 'email:rfc', 'max:190'],
                    str_ends_with($key, '_url') => ['nullable', 'url', 'max:300'],
                    $key === 'whatsapp_number' => ['nullable', 'regex:/^[0-9+\s-]{10,16}$/'],
                    $key === 'ga4_id' => ['nullable', 'regex:/^G-[A-Z0-9]{4,20}$/'],
                    $key === 'meta_pixel_id' => ['nullable', 'regex:/^[0-9]{6,20}$/'],
                    $def[1] === 'textarea' => ['nullable', 'string', 'max:2000'],
                    default => ['nullable', 'string', 'max:300'],
                };
            }
        }

        return $rules;
    }

    public function update(Request $request)
    {
        $request->validate($this->rules(), [
            '*.email' => 'Enter a valid email address.',
            '*.url' => 'Enter a full web address starting with https://',
            'ga4_id.regex' => 'Use the format G-XXXXXXXXXX.',
            'meta_pixel_id.regex' => 'The pixel ID is digits only.',
            'whatsapp_number.regex' => 'Enter digits with country code, e.g. 923001234567.',
        ]);
        if (! $request->boolean('cod_enabled') && ! $request->boolean('bank_transfer_enabled')) {
            return back()->withErrors(['cod_enabled' => 'Keep at least one payment method enabled, or customers cannot check out.'])->withInput();
        }

        foreach (self::schema() as $fields) {
            foreach ($fields as $key => $def) {
                if ($def[1] === 'checkbox') {
                    Setting::put($key, $request->boolean($key) ? 1 : 0);
                } elseif ($def[1] === 'image') {
                    if ($request->hasFile($key)) Setting::put($key, \App\Support\ImageService::store($request->file($key), 'brand'));
                } elseif ($request->has($key)) {
                    $val = $request->input($key);
                    if ($def[1] === 'number') $val = max(0, (int) $val);
                    if ($key === 'whatsapp_number') $val = preg_replace('/\D/', '', (string) $val);
                    Setting::put($key, is_string($val) ? mb_substr($val, 0, 2000) : $val);
                }
            }
        }
        Admin::log('settings_updated');

        return back()->with('status', 'Settings saved.');
    }
}
