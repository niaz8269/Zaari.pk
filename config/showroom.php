<?php

/** Virtual store defaults. Stage 7 moves departments and entrance content into the admin dashboard. */
return [
    'enabled' => (bool) env('SHOWROOM_ENABLED', true),

    // Placeholder department list for the building (signage). Products and their order come from the database in a later stage.
    'departments' => [
        ['key' => 'new-arrivals', 'title' => 'New Arrivals', 'tagline' => 'Just landed', 'accent' => '#C9A24A', 'link' => '/collections/new-arrivals'],
        ['key' => 'premium-finds', 'title' => 'Premium Finds', 'tagline' => 'Selected pairs', 'accent' => '#D8C79A', 'link' => '/shop'],
        ['key' => 'nike', 'title' => 'Nike', 'tagline' => 'The Nike wall', 'accent' => '#C9A24A', 'link' => '/shop?q=nike'],
        ['key' => 'adidas', 'title' => 'Adidas', 'tagline' => 'The Adidas wall', 'accent' => '#C9A24A', 'link' => '/shop?q=adidas'],
        ['key' => 'puma', 'title' => 'Puma', 'tagline' => 'The Puma wall', 'accent' => '#C9A24A', 'link' => '/shop?q=puma'],
        ['key' => 'new-balance', 'title' => 'New Balance', 'tagline' => 'The New Balance wall', 'accent' => '#C9A24A', 'link' => '/shop?q=new+balance'],
        ['key' => 'running', 'title' => 'Running Shoes', 'tagline' => 'Built to move', 'accent' => '#C9A24A', 'link' => '/shop'],
        ['key' => 'casual-sneakers', 'title' => 'Casual Sneakers', 'tagline' => 'Everyday pairs', 'accent' => '#C9A24A', 'link' => '/shop'],
        ['key' => 'sports', 'title' => 'Sports Footwear', 'tagline' => 'Court and field', 'accent' => '#C9A24A', 'link' => '/shop'],
        ['key' => 'best-deals', 'title' => 'Best Deals', 'tagline' => 'Priced to go', 'accent' => '#B5543C', 'link' => '/shop?sale=1'],
    ],
];
