<?php

/**
 * WhatsApp Business Platform (Meta Cloud API). Credentials come from .env only; never commit them.
 * With provider "manual" (the default) nothing is sent automatically: staff open each chat by hand and mark it sent.
 */
return [
    'provider' => env('WHATSAPP_PROVIDER', 'manual'),          // manual | meta
    'token' => env('WHATSAPP_TOKEN'),
    'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
    'api_version' => env('WHATSAPP_API_VERSION', 'v21.0'),
    'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),            // webhook subscription check
    'app_secret' => env('WHATSAPP_APP_SECRET'),                // webhook signature check: unsigned calls are rejected

    // Approved template for new-arrival messages. Body variables, in order: {{1}} first name, {{2}} product, {{3}} price, {{4}} link.
    // The preview below is what ZAARI stores in the message log and shows staff; the approved wording at Meta is what customers receive.
    'template' => [
        'name' => env('WHATSAPP_TEMPLATE_NEW_ARRIVAL'),
        'language' => env('WHATSAPP_TEMPLATE_LANGUAGE', 'en'),
        'preview' => 'Hi {{1}}, a pair you may like just arrived at ZAARI: {{2}} (Rs. {{3}}). View it here: {{4}}  Reply STOP to opt out.',
    ],

    'daily_cap' => (int) env('WHATSAPP_DAILY_CAP', 200),        // automated messages per day, a safety limit
    'seconds_between_messages' => (int) env('WHATSAPP_SECONDS_BETWEEN', 2),
];
