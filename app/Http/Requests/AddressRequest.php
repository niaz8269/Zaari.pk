<?php

namespace App\Http\Requests;

use App\Rules\PakistaniMobile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create or edit a saved address. Ownership of an existing address is checked by AddressPolicy in the controller. */
class AddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'label' => 'nullable|string|max:40',
            'name' => 'required|string|min:2|max:120',
            'phone' => ['required', new PakistaniMobile],
            'province' => ['required', Rule::in(array_keys(config('zaari.provinces')))],
            'city' => 'required|string|min:2|max:80',
            'address' => 'required|string|min:8|max:500',
            'postal_code' => 'nullable|string|max:10',
            'is_default' => 'nullable|boolean',
        ];
    }
}
