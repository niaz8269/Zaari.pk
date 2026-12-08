<?php

use App\Models\Setting;

if (! function_exists('setting')) {
    function setting(string $key, mixed $default = null): mixed
    {
        return Setting::get($key, $default);
    }
}

if (! function_exists('pkr')) {
    function pkr(int|float|null $amount): string
    {
        return 'Rs. '.number_format((float) $amount);
    }
}

if (! function_exists('wa_link_to')) {
    /** WhatsApp link to a customer's Pakistani mobile (03XXXXXXXXX -> 923XXXXXXXXX). */
    function wa_link_to(string $phone, ?string $text = null): string
    {
        $d = preg_replace('/\D/', '', $phone);
        $d = str_starts_with($d, '0') ? '92'.substr($d, 1) : $d;

        return 'https://wa.me/'.$d.($text ? '?text='.rawurlencode($text) : '');
    }
}

if (! function_exists('wa_link')) {
    function wa_link(?string $text = null): string
    {
        $n = preg_replace('/\D/', '', (string) setting('whatsapp_number'));

        return 'https://wa.me/'.$n.($text ? '?text='.rawurlencode($text) : '');
    }
}

if (! function_exists('clean_html')) {
    /** Sanitise staff-written HTML before printing it unescaped. */
    function clean_html(?string $html): string
    {
        return \App\Support\Html::clean($html);
    }
}
