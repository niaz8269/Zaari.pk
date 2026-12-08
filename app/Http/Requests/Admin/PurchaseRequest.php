<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create or edit a bulk purchase. Permission is enforced by the `staff:procurement` route middleware. */
class PurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Accept "1,234.50" from the form. */
    protected function prepareForValidation(): void
    {
        $clean = [];
        foreach (['purchase_price', 'exchange_rate', 'transport_cost', 'customs_cost', 'other_cost', 'amount_paid_pkr'] as $f) {
            if ($this->has($f) && is_string($this->input($f))) $clean[$f] = str_replace([',', ' '], '', $this->input($f));
        }
        if (($this->input('currency') ?? 'PKR') === 'PKR') $clean['exchange_rate'] = '1';
        $this->merge($clean);
    }

    public function rules(): array
    {
        $id = $this->route('purchase')?->id;
        $money = ['nullable', 'regex:/^\d{1,10}(\.\d{1,2})?$/'];

        return [
            'lot_number' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('purchases', 'lot_number')->ignore($id)],
            'supplier_id' => ['required', Rule::exists('suppliers', 'id')],
            'purchase_date' => ['required', 'date', 'before_or_equal:today'],
            'currency' => ['required', Rule::in(array_keys(config('zaari.procurement.currencies')))],
            'exchange_rate' => ['required', 'regex:/^\d{1,8}(\.\d{1,6})?$/', 'gt:0'],
            'purchase_price' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'transport_cost' => $money,
            'customs_cost' => $money,
            'other_cost' => ['nullable', 'regex:/^-?\d{1,10}(\.\d{1,2})?$/'], // negative = supplier credit
            'amount_paid_pkr' => $money,
            'bales_expected' => ['nullable', 'integer', 'min:0', 'max:500'],
            'pairs_expected' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ];
    }

    public function messages(): array
    {
        return [
            'lot_number.regex' => 'Use letters, numbers, dots, dashes and underscores only (it becomes part of every pair SKU).',
            'lot_number.unique' => 'That lot number is already used.',
            '*.regex' => 'Enter a valid amount with at most two decimals.',
            'purchase_date.before_or_equal' => 'The purchase date cannot be in the future.',
        ];
    }
}
