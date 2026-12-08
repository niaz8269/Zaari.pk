<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\MenuItem;
use App\Services\CartService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CartService::class);
    }

    public function boot(): void
    {
        Paginator::defaultView('partials.pagination');

        // Behind a CDN/proxy the request may look like plain HTTP; always generate https links in production.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        RateLimiter::for('login', fn (Request $r) => Limit::perMinute(8)->by($r->ip().'|'.$r->input('email')));
        RateLimiter::for('forms', fn (Request $r) => Limit::perMinute(20)->by($r->ip()));

        View::composer('layouts.app', function ($view) {
            // Not cached: the cache store only unserialises scalars/arrays (cache.serializable_classes), and these are tiny queries.
            $menus = MenuItem::where('is_active', true)->orderBy('position')->get()->groupBy('location');
            $header = $menus['header'] ?? collect();
            $mega = Category::with('children')->whereNull('parent_id')->where('is_active', true)->get()->keyBy(fn ($c) => '/category/'.$c->slug);
            $view->with([
                'headerMenu' => $header,
                'footerMenus' => $menus,
                'megaCategories' => $mega,
                'cartCount' => app(CartService::class)->count(),
            ]);
        });

        // Child views render before the layout, so cards get wishlist state from their own composer.
        View::composer('partials.product-card', function ($view) {
            static $ids = null;
            $ids ??= auth()->check() ? auth()->user()->wishlist()->pluck('product_id')->all() : [];
            $view->with('wishIds', $ids);
        });
    }
}
