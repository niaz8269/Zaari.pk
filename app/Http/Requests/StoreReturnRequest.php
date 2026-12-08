<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** A return or exchange for one of the customer's own orders, inside the return window (OrderPolicy::requestReturn). */
class StoreReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::forUser($this->user())->authorize('requestReturn', $this->route('order'));

        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['return', 'exchange'])],
            'reason' => 'required|string|max:120',
            'details' => 'nullable|string|max:2000',
            'items' => 'required|array|min:1',
            'items.*.order_item_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1|max:10',
            'items.*.exchange_variant_id' => 'nullable|integer|exists:product_variants,id',
            'photos' => 'nullable|array|max:4',
            'photos.*' => 'image|mimes:jpg,jpeg,png,webp|max:4096',
        ];
    }
}
