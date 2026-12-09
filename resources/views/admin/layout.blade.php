<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Admin') | ZAARI Admin</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('brand/zaari-symbol-gold.svg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#F7F5EF]" x-data="{ nav: false }">
@php
    $u = auth()->user();
    $links = [
        ['Dashboard', 'admin.dashboard', [], 'dashboard'],
        ['Reports', 'admin.reports', [], 'dashboard'],
        ['Orders', 'admin.orders.index', [], 'orders'],
        ['Returns & exchanges', 'admin.returns.index', [], 'returns'],
        ['Products', 'admin.products.index', [], 'products'],
        ['Inventory', 'admin.inventory.index', [], 'inventory'],
        ['Bulk purchases', 'admin.purchases.index', [], 'procurement'],
        ['Suppliers', 'admin.resource.index', ['suppliers'], 'procurement'],
        ['Bales', 'admin.bales.index', [], 'sorting'],
        ['Receiving', 'admin.receiving.index', [], 'sorting'],
        ['Sorting', 'admin.sorting.index', [], 'sorting'],
        ['Inspection', 'admin.inspection.index', [], 'sorting'],
        ['Individual pairs', 'admin.pairs.index', [], 'sorting'],
        ['Cost allocation', 'admin.allocation.index', [], 'procurement'],
        ['Pair inventory', 'admin.pair-inventory', [], 'procurement'],
        ['Lot profitability', 'admin.lot-profitability.index', [], 'procurement'],
        ['Procurement reports', 'admin.procurement-reports', [], 'procurement'],
        ['Categories', 'admin.resource.index', ['categories'], 'products'],
        ['Collections', 'admin.resource.index', ['collections'], 'marketing'],
        ['Options & sizes', 'admin.resource.index', ['option-values'], 'products'],
        ['Size guides', 'admin.resource.index', ['size-guides'], 'products'],
        ['Customers', 'admin.customers.index', [], 'customers'],
        ['Customer leads', 'admin.leads.index', [], 'leads'],
        ['Lead segments', 'admin.lead-segments.index', [], 'leads'],
        ['Campaigns', 'admin.campaigns.index', [], 'leads_marketing'],
        ['Virtual store', 'admin.showroom.settings', [], 'showroom'],
        ['Showroom departments', 'admin.showroom.sections', [], 'showroom'],
        ['Showroom 3D models', 'admin.showroom.models', [], 'showroom'],
        ['Showroom report', 'admin.showroom.report', [], 'showroom'],
        ['Demand insights', 'admin.lead-demand', [], 'leads'],
        ['Lead conversion', 'admin.lead-conversion', [], 'leads'],
        ['Reviews', 'admin.reviews', [], 'reviews'],
        ['Coupons', 'admin.resource.index', ['coupons'], 'marketing'],
        ['Banners', 'admin.resource.index', ['banners'], 'marketing'],
        ['Redirects (301)', 'admin.redirects.index', [], 'cms'],
        ['Subscribers', 'admin.subscribers', [], 'marketing'],
        ['Abandoned carts', 'admin.carts', [], 'marketing'],
        ['Homepage sections', 'admin.resource.index', ['homepage-sections'], 'cms'],
        ['Navigation', 'admin.resource.index', ['menu-items'], 'cms'],
        ['Pages', 'admin.resource.index', ['pages'], 'cms'],
        ['Blog', 'admin.resource.index', ['posts'], 'cms'],
        ['Blog categories', 'admin.resource.index', ['post-categories'], 'cms'],
        ['FAQs', 'admin.resource.index', ['faqs'], 'cms'],
        ['Testimonials', 'admin.resource.index', ['testimonials'], 'cms'],
        ['Shipping rates', 'admin.resource.index', ['shipping-rates'], 'settings'],
        ['Settings', 'admin.settings', [], 'settings'],
        ['Staff & roles', 'admin.users', [], 'settings'],
        ['Activity log', 'admin.activity', [], 'settings'],
    ];
@endphp
<div class="lg:grid lg:grid-cols-[250px_1fr]">
    <aside class="fixed inset-y-0 left-0 z-40 w-64 -translate-x-full overflow-y-auto bg-ink p-5 text-ivory transition lg:static lg:w-auto lg:translate-x-0" :class="nav && '!translate-x-0'">
        <a href="{{ route('admin.dashboard') }}" class="block"><img src="{{ asset('brand/zaari-wordmark-white.svg') }}" alt="ZAARI" class="h-5 w-auto"><span class="mt-1 block text-[10px] uppercase tracking-[.25em] text-gold">Admin</span></a>
        <nav class="mt-8 space-y-0.5 text-sm" aria-label="Admin">
            @foreach($links as [$label, $route, $params, $perm])
                @if($u->allows($perm))
                <a href="{{ route($route, $params) }}" class="block px-3 py-2 {{ request()->url() === route($route, $params) || (count($params) && request()->is('admin/r/'.$params[0].'*')) ? 'bg-ivory/10 text-white' : 'text-ivory/70 hover:bg-ivory/5 hover:text-white' }}">{{ $label }}</a>
                @endif
            @endforeach
        </nav>
        <div class="mt-8 border-t border-ivory/10 pt-4 text-xs text-ivory/60">
            <a href="{{ route('home') }}" target="_blank" class="block hover:text-white">View storefront ↗</a>
            <form method="post" action="{{ route('logout') }}" class="mt-2">@csrf<button class="hover:text-white">Sign out ({{ $u->name }})</button></form>
        </div>
    </aside>
    <div x-show="nav" x-cloak class="fixed inset-0 z-30 bg-ink/40 lg:hidden" @click="nav = false"></div>

    <div class="min-w-0">
        <div class="flex items-center gap-3 border-b border-line bg-white px-4 py-3 lg:hidden"><button @click="nav = true" aria-label="Menu" class="p-1">☰</button><span class="text-sm font-medium">@yield('title', 'Admin')</span></div>
        <main class="p-4 sm:p-6 lg:p-8">
            @if(session('status'))<div class="mb-4 border border-ok/30 bg-green-50 px-4 py-3 text-sm text-ok" role="status">{{ session('status') }}</div>@endif
            @if($errors->any())<div class="mb-4 border border-sale/30 bg-red-50 px-4 py-3 text-sm text-sale" role="alert"><ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
