<?php

/**
 * Virtual store defaults. Stage 7 moves departments, rules and entrance content into the admin dashboard.
 * Each department is filled from real products by its rule; a department with nothing available is hidden.
 *
 * Rule types: newest (published in the last N days), premium (featured, or condition grade A), brand, keywords (words in the category, name or type), sale (on sale right now).
 */
return [
    'enabled' => (bool) env('SHOWROOM_ENABLED', true),
    'slots_per_department' => 13,          // 3 shelves x 4 places + the feature plinth
    'cache_seconds' => 60,
    'title' => 'Step inside ZAARI.',
    'subtitle' => 'Walk through a boutique of real, inspected pairs. Every shoe, price and size you see is live from our stock.',
    'screen_text' => 'THE VIRTUAL STORE',
    'quality' => 'auto',                    // auto | high | balanced | performance (the starting quality for new visitors)
    'model_max_mb' => (int) env('SHOWROOM_MODEL_MAX_MB', 15),                  // largest 3D model upload
    'model_max_triangles' => (int) env('SHOWROOM_MODEL_MAX_TRIANGLES', 150000),       // most triangles allowed in one model
    'audio' => (bool) env('SHOWROOM_AUDIO', true),   // offer the optional sound (always off until the visitor turns it on)

    'departments' => [
        ['key' => 'new-arrivals', 'title' => 'New Arrivals', 'tagline' => 'Just landed', 'accent' => '#C9A24A', 'link' => '/collections/new-arrivals', 'rule' => ['type' => 'newest', 'days' => 45]],
        ['key' => 'premium-finds', 'title' => 'Premium Finds', 'tagline' => 'Selected pairs', 'accent' => '#D8C79A', 'link' => '/shop', 'rule' => ['type' => 'premium']],
        ['key' => 'nike', 'title' => 'Nike', 'tagline' => 'The Nike wall', 'accent' => '#C9A24A', 'link' => '/shop?q=nike', 'rule' => ['type' => 'brand', 'brand' => 'Nike']],
        ['key' => 'adidas', 'title' => 'Adidas', 'tagline' => 'The Adidas wall', 'accent' => '#C9A24A', 'link' => '/shop?q=adidas', 'rule' => ['type' => 'brand', 'brand' => 'Adidas']],
        ['key' => 'puma', 'title' => 'Puma', 'tagline' => 'The Puma wall', 'accent' => '#C9A24A', 'link' => '/shop?q=puma', 'rule' => ['type' => 'brand', 'brand' => 'Puma']],
        ['key' => 'new-balance', 'title' => 'New Balance', 'tagline' => 'The New Balance wall', 'accent' => '#C9A24A', 'link' => '/shop?q=new+balance', 'rule' => ['type' => 'brand', 'brand' => 'New Balance']],
        ['key' => 'running', 'title' => 'Running Shoes', 'tagline' => 'Built to move', 'accent' => '#C9A24A', 'link' => '/shop?q=running', 'rule' => ['type' => 'keywords', 'words' => ['running', 'runner']]],
        ['key' => 'casual-sneakers', 'title' => 'Casual Sneakers', 'tagline' => 'Everyday pairs', 'accent' => '#C9A24A', 'link' => '/shop?q=sneaker', 'rule' => ['type' => 'keywords', 'words' => ['sneaker', 'casual']]],
        ['key' => 'sports', 'title' => 'Sports Footwear', 'tagline' => 'Court and field', 'accent' => '#C9A24A', 'link' => '/shop?q=sport', 'rule' => ['type' => 'keywords', 'words' => ['sport']]],
        ['key' => 'best-deals', 'title' => 'Best Deals', 'tagline' => 'Priced to go', 'accent' => '#B5543C', 'link' => '/shop?sale=1', 'rule' => ['type' => 'sale']],
    ],
];
