<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\MenuItem;
use App\Services\CartService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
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
        foreach ([\App\Models\Product::class, \App\Models\Category::class, \App\Models\Collection::class, \App\Models\Post::class, \App\Models\Page::class] as $m) $m::observe(\App\Observers\SlugRedirectObserver::class);

        // Catch N+1 queries early: outside production, lazy loading is logged (never thrown, never active on the live site).
        if (! $this->app->isProduction()) {
            Model::preventLazyLoading();
            Model::handleLazyLoadingViolationUsing(function ($model, string $relation) {
                logger()->warning('Lazy loading: '.get_class($model).'::'.$relation.' ('.(request()?->path() ?? 'cli').')');
            });
        }

        // Behind a CDN/proxy the request may look like plain HTTP; always generate https links in production.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        // Guessing one account is stopped per IP+email; many accounts from one IP is stopped by the second limit.
        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by('login-acct|'.$r->ip().'|'.strtolower((string) $r->input('email'))),
            Limit::perMinute(20)->by('login-ip|'.$r->ip()),
        ]);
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
