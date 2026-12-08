<?php

namespace App\Support;

/**
 * International phone numbers, stored as E.164 (+923001234567).
 * Pakistan is validated strictly (mobile: +92 3XX XXXXXXX); other countries by E.164 length rules.
 */
class Phone
{
    /** @return string|null E.164 or null when the number is not valid */
    public static function e164(?string $input, string $country = 'PK'): ?string
    {
        $raw = trim((string) $input);
        $digits = preg_replace('/\D/', '', $raw);
        if ($digits === '' || strlen($digits) > 20) return null;

        $dial = config("leads.countries.$country.dial", '92');
        if (str_starts_with($raw, '+')) { /* already international */ }
        elseif (str_starts_with($digits, '00')) $digits = substr($digits, 2);
        elseif (str_starts_with($digits, $dial) && self::plausibleFull($digits, $dial)) { /* typed with the code, no plus */ }
        else $digits = $dial.ltrim($digits, '0');

        if (! preg_match('/^[1-9]\d{7,14}$/', $digits)) return null;
        if (str_starts_with($digits, '92') && ! preg_match('/^923\d{9}$/', $digits)) return null; // Pakistan: mobiles only

        return '+'.$digits;
    }

    /** Typed "923001234567"-style: long enough to include the code. */
    protected static function plausibleFull(string $digits, string $dial): bool
    {
        return $dial === '92' ? (bool) preg_match('/^923\d{9}$/', $digits) : strlen($digits) >= strlen($dial) + 8;
    }

    /** Local 03XXXXXXXXX form used by users/orders, or null for non-Pakistani numbers. */
    public static function local(?string $e164): ?string
    {
        return $e164 && preg_match('/^\+92(3\d{9})$/', $e164, $m) ? '0'.$m[1] : null;
    }

    /** Digits only, as wa.me expects. */
    public static function wa(?string $e164): string
    {
        return preg_replace('/\D/', '', (string) $e164);
    }

    public static function display(?string $e164): string
    {
        if (! $e164) return '';
        if (preg_match('/^\+92(3\d\d)(\d{7})$/', $e164, $m)) return "+92 {$m[1]} {$m[2]}";

        return $e164;
    }

    /** Last four digits only, for people without permission to see full numbers. */
    public static function mask(?string $e164): string
    {
        return $e164 ? '••••••'.substr($e164, -4) : '';
    }
}
