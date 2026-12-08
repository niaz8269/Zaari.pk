<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Admin;
use Illuminate\Http\Request;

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

    public function update(Request $request)
    {
        foreach (self::schema() as $fields) {
            foreach ($fields as $key => $def) {
                if ($def[1] === 'checkbox') {
                    Setting::put($key, $request->boolean($key) ? 1 : 0);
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
