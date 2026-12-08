<?php

namespace App\Http\Requests;

use App\Rules\PakistaniMobile;
use Illuminate\Foundation\Http\FormRequest;

/** Only name, phone and the marketing choice can change here. Email and role are deliberately not accepted. */
class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|min:2|max:120',
            'phone' => ['nullable', new PakistaniMobile],
            'marketing_consent' => 'nullable|boolean',
        ];
    }
}
