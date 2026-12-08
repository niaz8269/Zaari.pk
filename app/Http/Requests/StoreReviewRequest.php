<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ['rating' => 'required|integer|min:1|max:5', 'title' => 'nullable|string|max:120', 'body' => 'required|string|min:10|max:1500'];
    }
}
