<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php
        $pageTitle = trim($__env->yieldContent('title'));
        $fullTitle = $pageTitle ? (str_contains($pageTitle, 'ZAARI') ? $pageTitle : $pageTitle.' | ZAARI') : 'ZAARI | Premium Footwear in Pakistan';
        $desc = trim($__env->yieldContent('description')) ?: 'ZAARI: premium footwear designed in Pakistan. Considered design, honest materials, nationwide delivery and Cash on Delivery.';
        $canonical = trim($__env->yieldContent('canonical')) ?: url()->current().((int) request()->query('page') > 1 && request()->routeIs('shop', 'category.show', 'collections.show', 'brand.show', 'journal', 'journal.category') ? '?page='.(int) request()->query('page') : '');
        $ogImage = trim($__env->yieldContent('og_image')) ?: asset('brand/zaari-wordmark-foil-on-ivory.jpg');
    @endphp
    <title>{{ $fullTitle }}</title>
    <meta name="description" content="{{ $desc }}">
    <link rel="canonical" href="{{ $canonical }}">
    @if(!empty($preview))<meta name="robots" content="noindex, nofollow">@endif
    @hasSection('noindex')<meta name="robots" content="{{ trim($__env->yieldContent('robots')) ?: 'noindex, nofollow' }}">@endif
    <meta property="og:site_name" content="ZAARI">
    <meta property="og:type" content="@yield('og_type', 'website')">
    <meta property="og:title" content="{{ $fullTitle }}">
    <meta property="og:description" content="{{ $desc }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:image" content="{{ $ogImage }}">
    <meta name="twitter:card" content="summary_large_image">
    @if(setting('gsc_verification'))<meta name="google-site-verification" content="{{ setting('gsc_verification') }}">@endif

    <link rel="icon" type="image/svg+xml" href="{{ asset('brand/zaari-symbol-gold.svg') }}">
    <link rel="apple-touch-icon" href="{{ asset('brand/zaari-symbol-gold.png') }}">
    <link rel="preload" href="{{ asset('fonts/inter-latin-400-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('fonts/cormorant-garamond-latin-500-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => 'ZAARI', 'url' => url('/'), 'logo' => asset('brand/zaari-symbol-gold.png'), 'email' => setting('support_email'), 'sameAs' => array_values(array_filter([setting('instagram_url'), setting('facebook_url'), setting('tiktok_url')]))], JSON_UNESCAPED_SLASHES) !!}</script>
    @stack('schema')
    @if(setting('ga4_id'))
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ setting('ga4_id') }}"></script>
        <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config','{{ setting('ga4_id') }}');</script>
    @endif
    @if(setting('meta_pixel_id'))
        <script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','{{ setting('meta_pixel_id') }}');fbq('track','PageView');</script>
    @endif
    <script>(function(d){try{if(!matchMedia('(prefers-reduced-motion: reduce)').matches){d.classList.add('motion');setTimeout(function(){if(!window.zaariMotion)d.classList.remove('motion')},4000);if(location.pathname==='/'&&!sessionStorage.getItem('zi')){d.classList.add('intro');sessionStorage.setItem('zi','1')}}}catch(e){}})(document.documentElement)</script>
    <noscript><style>[data-reveal],[data-split]{opacity:1!important;transform:none!important;clip-path:none!important;visibility:visible!important}</style></noscript>
</head>
<body class="theme-boutique" data-cart-count="{{ $cartCount ?? 0 }}">
@if(!empty($preview))<div class="bg-gold px-4 py-2 text-center text-xs font-semibold uppercase tracking-widest text-ink" role="status">Staff preview: this is not public unless its status is Published and its go-live time has passed</div>@endif
    <div id="nav-progress" aria-hidden="true"></div>
    <a href="#main" class="sr-only z-[60] bg-ink px-4 py-3 text-sm text-ivory focus:not-sr-only focus:fixed focus:left-2 focus:top-2">Skip to content</a>
    @include('partials.header')

    @include('partials.flash')
    <main id="main">@yield('content')</main>

    @include('partials.footer')
    @include('partials.cart-drawer')
    @include('partials.search')
    @include('partials.quickview')
    @if(request()->routeIs('home') && ! request()->cookie('zaari_lead')) @include('partials.lead-popup') @endif

    <a href="{{ wa_link('Hello ZAARI, I need help with ') }}" target="_blank" rel="noopener" aria-label="Chat with us on WhatsApp"
       class="wa-fab fixed bottom-4 right-4 z-30 flex h-11 w-11 items-center lg:bottom-5 lg:right-5 lg:h-12 lg:w-12 justify-center rounded-full bg-[#25D366] text-white shadow-lg transition hover:scale-105">
        <svg viewBox="0 0 24 24" class="h-6 w-6 fill-current"><path d="M12.04 2a9.9 9.9 0 0 0-8.5 14.9L2 22l5.25-1.5A9.9 9.9 0 1 0 12.04 2Zm5.8 14.1c-.25.7-1.45 1.35-2 1.4-.52.05-1 .24-3.4-.7-2.9-1.15-4.75-4.1-4.9-4.3-.14-.2-1.15-1.5-1.15-2.9 0-1.4.73-2.07 1-2.35.26-.28.57-.35.76-.35h.55c.18 0 .42-.07.65.5.25.58.84 2 .9 2.15.07.14.12.3.02.5-.1.2-.14.3-.28.47l-.42.5c-.14.14-.28.3-.12.58.16.28.7 1.15 1.5 1.86 1.03.92 1.9 1.2 2.17 1.34.28.14.44.12.6-.07.17-.2.7-.82.9-1.1.18-.28.37-.23.62-.14.26.1 1.64.77 1.92.9.28.15.47.22.54.34.07.12.07.7-.18 1.4Z"/></svg>
    </a>

    <div x-data x-show="$store.ui.toast" x-cloak x-transition.opacity.duration.300ms
         class="fixed bottom-20 left-1/2 z-50 -translate-x-1/2 bg-ink px-5 py-3 text-sm text-ivory shadow-lg" role="status" aria-live="polite" x-text="$store.ui.toast"></div>

    @stack('scripts')
</body>
</html>
