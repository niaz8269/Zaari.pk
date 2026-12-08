<?php

return [
    'currency' => 'PKR',
    'currency_symbol' => 'Rs.',

    'provinces' => [
        'Punjab' => ['Lahore', 'Faisalabad', 'Rawalpindi', 'Multan', 'Gujranwala', 'Sialkot', 'Bahawalpur', 'Sargodha', 'Sahiwal', 'Gujrat', 'Jhelum', 'Sheikhupura', 'Other'],
        'Sindh' => ['Karachi', 'Hyderabad', 'Sukkur', 'Larkana', 'Nawabshah', 'Mirpur Khas', 'Other'],
        'Khyber Pakhtunkhwa' => ['Peshawar', 'Mardan', 'Abbottabad', 'Swat', 'Kohat', 'Mansehra', 'Other'],
        'Balochistan' => ['Quetta', 'Gwadar', 'Turbat', 'Khuzdar', 'Other'],
        'Islamabad Capital Territory' => ['Islamabad'],
        'Azad Jammu & Kashmir' => ['Muzaffarabad', 'Mirpur', 'Kotli', 'Other'],
        'Gilgit-Baltistan' => ['Gilgit', 'Skardu', 'Other'],
    ],

    'order_statuses' => ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled', 'returned'],
    'payment_statuses' => ['pending', 'awaiting_verification', 'paid', 'failed', 'refunded'],

    // Bulk procurement. "procurement" = money (purchases, costs, allocation, reports); "sorting" = floor work (receiving, sorting, inspection, photos).
    'procurement' => [
        'currencies' => ['PKR' => 'Pakistani rupee', 'USD' => 'US dollar', 'GBP' => 'British pound', 'EUR' => 'Euro', 'AED' => 'UAE dirham', 'SAR' => 'Saudi riyal', 'CNY' => 'Chinese yuan'],
        'purchase_statuses' => ['ordered' => 'Ordered', 'in_transit' => 'In transit', 'received' => 'Received', 'closed' => 'Closed', 'cancelled' => 'Cancelled'],
        'payment_statuses' => ['unpaid' => 'Unpaid', 'partial' => 'Part paid', 'paid' => 'Paid'],
        // label, and a colour family used for the badge
        'pair_statuses' => [
            'received' => ['Received', 'slate'], 'awaiting_sorting' => ['Awaiting sorting', 'slate'], 'awaiting_inspection' => ['Awaiting inspection', 'amber'],
            'sellable' => ['Sellable', 'green'], 'requires_cleaning' => ['Requires cleaning', 'amber'], 'requires_repair' => ['Requires repair', 'amber'],
            'unsellable' => ['Unsellable', 'red'], 'rejected' => ['Rejected', 'red'],
            'listed' => ['Listed for sale', 'blue'], 'reserved' => ['Reserved', 'blue'], 'sold' => ['Sold', 'ink'],
        ],
        'grades' => ['A' => 'A: like new', 'B' => 'B: good', 'C' => 'C: fair', 'D' => 'D: worn'],
        'shoe_types' => ['sneaker' => 'Sneaker', 'loafer' => 'Loafer', 'formal' => 'Formal shoe', 'boot' => 'Boot', 'sandal' => 'Sandal / chappal', 'heel' => 'Heel', 'flat' => 'Flat', 'sports' => 'Sports / running', 'other' => 'Other'],
        'document_types' => ['invoice' => 'Supplier invoice', 'customs' => 'Customs / import', 'payment_proof' => 'Payment proof', 'packing_list' => 'Packing list', 'other' => 'Other'],
    ],

    'payment_methods' => [
        'cod' => 'Cash on Delivery',
        'bank_transfer' => 'Bank Transfer',
    ],

    'roles' => [
        'admin' => ['*'],
        'manager' => ['dashboard', 'products', 'inventory', 'orders', 'customers', 'marketing', 'cms', 'returns', 'reviews', 'procurement', 'sorting', 'leads', 'leads_marketing'],
        'staff' => ['dashboard', 'orders', 'inventory', 'returns', 'sorting'],
    ],

    // Defaults for Setting::get() — overridable from /admin/settings
    'defaults' => [
        'store_name' => 'ZAARI',
        'store_tagline' => 'Footwear, considered.',
        'store_email' => 'info@zaari.pk',
        'support_email' => 'support@zaari.pk',
        'sales_email' => 'sales@zaari.pk',
        'contact_email' => 'contact@zaari.pk',
        'noreply_email' => 'support@zaari.pk',
        'whatsapp_number' => '923000000000',   // PLACEHOLDER: replace in admin settings
        'phone' => '+92 300 0000000',          // PLACEHOLDER
        'address' => 'Lahore, Pakistan',       // PLACEHOLDER
        'announcement' => 'Nationwide delivery · Cash on Delivery · Easy size exchange',
        'low_stock_threshold' => 3,
        'return_window_days' => 7,
        'exchange_window_days' => 7,
        'returns_enabled' => 1,
        'tax_rate' => 0,
        'free_shipping_over' => 5000,
        'default_shipping_rate' => 300,
        'cod_enabled' => 1,
        'cod_fee' => 0,
        'bank_transfer_enabled' => 1,
        'bank_name' => 'Your Bank',            // PLACEHOLDER
        'bank_account_title' => 'ZAARI',       // PLACEHOLDER
        'bank_account_number' => 'PK00XXXX0000000000000000', // PLACEHOLDER
        'stock_deduct_on' => 'placement',      // placement | confirmation
        'ga4_id' => '',
        'meta_pixel_id' => '',
        'gsc_verification' => '',
        'instagram_url' => '',
        'facebook_url' => '',
        'tiktok_url' => '',
        'brand_story_title' => 'Made to be worn, not just seen.',
        'brand_story_body' => 'ZAARI is built on a simple idea: premium footwear should feel effortless. Considered design, honest materials and a fit you can trust.',
    ],
];
