<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Describe or inspect one pair. Money fields are validated here but only applied for users with the procurement permission. */
class PairRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $clean = [];
        foreach (['estimated_value', 'selling_price'] as $f) {
            if ($this->has($f) && is_string($this->input($f))) $clean[$f] = str_replace([',', ' '], '', $this->input($f));
        }
        $this->merge($clean);
    }

    public function rules(): array
    {
        return [
            'brand' => 'nullable|string|max:120',
            'model' => 'nullable|string|max:160',
            'shoe_type' => ['nullable', Rule::in(array_keys(config('zaari.procurement.shoe_types')))],
            'size' => ['nullable', 'regex:/^\d{1,2}(\.\d)?$/'],
            'size_system' => ['nullable', Rule::in(['EU', 'UK', 'US'])],
            'colour' => 'nullable|string|max:60',
            'grade' => ['nullable', Rule::in(array_keys(config('zaari.procurement.grades')))],
            'defects' => 'nullable|string|max:2000',
            'inspection_notes' => 'nullable|string|max:3000',
            'estimated_value' => ['nullable', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'selling_price' => 'nullable|integer|min:0|max:10000000',
            // used by "complete inspection"
            'outcome' => ['nullable', Rule::in(['sellable', 'requires_cleaning', 'requires_repair', 'unsellable'])],
        ];
    }

    public function messages(): array
    {
        return [
            'size.regex' => 'Enter the size as a number, e.g. 42 or 8.5.',
            'estimated_value.regex' => 'Enter a valid amount with at most two decimals.',
        ];
    }
}
