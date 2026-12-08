<?php

namespace App\Rules;

use App\Http\Controllers\CheckoutController;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Accepts 0300 1234567, 03001234567, +92 300 1234567, 0092-300-1234567, 923001234567, 300-1234567. */
class PakistaniMobile implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $n = CheckoutController::normalizePhone((string) $value);
        if ($n === null || ! preg_match('/^03\d{9}$/', $n)) {
            $fail('Enter a valid Pakistani mobile number, e.g. 0300 1234567.');
        }
    }
}
