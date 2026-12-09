<?php

namespace App\Observers;

use App\Services\RedirectService;
use Illuminate\Database\Eloquent\Model;

/** When the slug of a public page changes, the old address keeps working through a 301. */
class SlugRedirectObserver
{
    public function updated(Model $m): void
    {
        if (! $m->wasChanged('slug')) return;
        $old = $m->getOriginal('slug'); $new = $m->slug;
        if (! $old || ! $new) return;
        $route = match (true) {
            $m instanceof \App\Models\Product => 'product.show',
            $m instanceof \App\Models\Category => 'category.show',
            $m instanceof \App\Models\Collection => 'collections.show',
            $m instanceof \App\Models\Post => 'journal.show',
            $m instanceof \App\Models\Page => 'page.show',
            default => null,
        };
        if (! $route) return;
        app(RedirectService::class)->remember(route($route, $old, false), route($route, $new, false), class_basename($m).' address changed');
    }
}
