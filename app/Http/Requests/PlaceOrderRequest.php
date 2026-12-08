<?php

namespace App\Http\Requests;

use App\Models\Setting;
use App\Rules\PakistaniMobile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The checkout form. Note what is NOT here: no prices, totals or shipping charges. The server rebuilds all of
 * them from the database (CartService::summary); a browser can never set what an order costs.
 */
class PlaceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Payment methods the shop currently accepts. */
    public static function enabledMethods(): array
    {
        $m = [];
        if (Setting::get('cod_enabled', 1)) $m['cod'] = ['label' => 'Cash on Delivery', 'hint' => 'Pay in cash when your order arrives.'];
        if (Setting::get('bank_transfer_enabled', 1)) $m['bank_transfer'] = ['label' => 'Bank Transfer', 'hint' => 'Transfer to our account; we dispatch after verifying your receipt.'];

        return $m;
    }

    public function rules(): array
    {
        return [
            'customer_name' => 'required|string|min:2|max:100',
            'email' => 'nullable|email|max:190',
            'phone' => ['required', new PakistaniMobile],
            'ship_name' => 'nullable|string|max:100',
            'ship_phone' => ['nullable', new PakistaniMobile],
            'ship_province' => ['required', Rule::in(array_keys(config('zaari.provinces')))],
            'ship_city' => 'required|string|min:2|max:80',
            'ship_address' => 'required|string|min:8|max:500',
            'ship_postal_code' => 'nullable|string|max:10',
            'payment_method' => ['required', Rule::in(array_keys(self::enabledMethods()))],
            'customer_note' => 'nullable|string|max:500',
            'save_address' => 'nullable|boolean',
            'marketing_consent' => 'nullable|boolean',
            'terms' => 'accepted',
            'idempotency_key' => 'nullable|string|max:64',
        ];
    }

    public function messages(): array
    {
        return [
            'terms.accepted' => 'Please accept the terms to place your order.',
        ];
    }
}
