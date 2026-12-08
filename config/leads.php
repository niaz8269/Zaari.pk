<?php

/** Lead-capture options. Edit here; no code changes needed. Keys are stored, labels are shown. */
return [
    'statuses' => [
        'new' => ['label' => 'New', 'colour' => 'blue'],
        'contacted' => ['label' => 'Contacted', 'colour' => 'amber'],
        'interested' => ['label' => 'Interested', 'colour' => 'green'],
        'follow_up' => ['label' => 'Follow-up Required', 'colour' => 'amber'],
        'converted' => ['label' => 'Converted', 'colour' => 'green'],
        'not_interested' => ['label' => 'Not Interested', 'colour' => 'grey'],
        'inactive' => ['label' => 'Inactive', 'colour' => 'grey'],
    ],

    'genders' => ['men' => 'Men', 'women' => 'Women', 'both' => 'Both'],

    'categories' => [
        'sneakers' => 'Sneakers', 'running' => 'Running Shoes', 'sports' => 'Sports Shoes', 'casual' => 'Casual Shoes',
        'formal' => 'Formal Shoes', 'boots' => 'Boots', 'sandals' => 'Slides / Sandals', 'any' => 'Any Interesting Finds',
    ],

    'brands' => [
        'nike' => 'Nike', 'adidas' => 'Adidas', 'puma' => 'Puma', 'new-balance' => 'New Balance', 'reebok' => 'Reebok', 'asics' => 'Asics',
        'converse' => 'Converse', 'vans' => 'Vans', 'skechers' => 'Skechers', 'under-armour' => 'Under Armour', 'other' => 'Other / No Preference',
    ],

    // Budget bands: [min, max] in whole rupees. null max = open ended; both null = flexible (matches any price).
    'budgets' => [
        'under_3000' => ['label' => 'Under Rs. 3,000', 'min' => 0, 'max' => 3000, 'tier' => 'budget'],
        '3000_5000' => ['label' => 'Rs. 3,000–5,000', 'min' => 3000, 'max' => 5000, 'tier' => 'budget'],
        '5000_8000' => ['label' => 'Rs. 5,000–8,000', 'min' => 5000, 'max' => 8000, 'tier' => 'mid'],
        '8000_12000' => ['label' => 'Rs. 8,000–12,000', 'min' => 8000, 'max' => 12000, 'tier' => 'mid'],
        '12000_plus' => ['label' => 'Rs. 12,000+', 'min' => 12000, 'max' => null, 'tier' => 'premium'],
        'flexible' => ['label' => 'Flexible / Depends on the product', 'min' => null, 'max' => null, 'tier' => 'flexible'],
    ],
    'budget_tiers' => ['budget' => 'Budget shoppers', 'mid' => 'Mid-range shoppers', 'premium' => 'Premium shoppers', 'flexible' => 'Flexible'],

    // UK sizes offered in the popup, and their EU equivalents (the shop's sizes are EU 36-46). Editable.
    'uk_sizes' => ['3', '4', '5', '6', '7', '8', '9', '10', '11', '12', '13'],
    'uk_to_eu' => ['3' => 36, '4' => 37, '5' => 38, '6' => 39, '7' => 40, '8' => 42, '9' => 43, '10' => 44, '11' => 45, '12' => 46, '13' => 47],

    // Dial codes offered in the popup. Others can be typed in full international form (+...).
    'countries' => [
        'PK' => ['name' => 'Pakistan', 'dial' => '92'], 'AE' => ['name' => 'United Arab Emirates', 'dial' => '971'],
        'SA' => ['name' => 'Saudi Arabia', 'dial' => '966'], 'GB' => ['name' => 'United Kingdom', 'dial' => '44'],
        'US' => ['name' => 'United States / Canada', 'dial' => '1'], 'QA' => ['name' => 'Qatar', 'dial' => '974'],
        'KW' => ['name' => 'Kuwait', 'dial' => '965'], 'OM' => ['name' => 'Oman', 'dial' => '968'], 'BH' => ['name' => 'Bahrain', 'dial' => '973'],
        'AU' => ['name' => 'Australia', 'dial' => '61'], 'DE' => ['name' => 'Germany', 'dial' => '49'], 'MY' => ['name' => 'Malaysia', 'dial' => '60'],
    ],

    'consent_version' => '2026-12-v1',
    'consent_contact_text' => 'ZAARI may contact me on WhatsApp about my enquiry, sizes and availability.',
    'consent_marketing_text' => 'Send me new arrivals and special offers on WhatsApp. I can opt out at any time.',

    'popup' => ['delay_ms' => 3000, 'dismiss_days' => 7, 'min_fill_seconds' => 4],

    // How product categories (matched by words in the category name/slug) and pair shoe types map onto the lead categories.
    'category_keywords' => [
        'sneakers' => ['sneaker', 'trainer'], 'running' => ['running', 'runner'], 'sports' => ['sport'],
        'casual' => ['casual', 'loafer'], 'formal' => ['formal', 'oxford', 'derby', 'brogue'], 'boots' => ['boot'], 'sandals' => ['sandal', 'slide', 'chappal', 'slipper'],
    ],
    'shoe_type_categories' => [
        'sneaker' => ['sneakers'], 'sports' => ['sports', 'running'], 'loafer' => ['casual'], 'formal' => ['formal'], 'boot' => ['boots'], 'sandal' => ['sandals'],
    ],
    // Leads in these statuses are never matched to new products.
    'match_excluded_statuses' => ['not_interested', 'inactive'],
];
