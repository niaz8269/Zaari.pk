<?php

namespace App\Services;

use App\Models\Redirect;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;

/**
 * Redirects are only consulted when a page is NOT found, so ordinary requests never pay for a lookup.
 * Chains are followed (old -> newer -> newest) but never more than 5 hops, and a loop is refused.
 */
class RedirectService
{
    public const MAX_HOPS = 5;

    /** @return array{0:string,1:int}|null [target, status] */
    public function resolve(string $path): ?array
    {
        $seen = []; $current = Redirect::normalise($path); $first = null; $status = 301;
        for ($i = 0; $i < self::MAX_HOPS; $i++) {
            if (isset($seen[$current])) return null;                      // a loop: do nothing rather than bounce forever
            $seen[$current] = true;
            $r = Redirect::where('from_path', $current)->where('is_active', true)->first();
            if (! $r) break;
            $first ??= $r; $status = $r->status_code;
            if (str_starts_with($r->to_url, '/')) {
                $current = Redirect::normalise($r->to_url); $target = $r->to_url;
            } else {
                $this->hit($first);

                return [$r->to_url, $status];
            }
        }
        if (! $first) return null;
        $this->hit($first);

        return [url($target ?? '/'), $status];
    }

    private function hit(Redirect $r): void
    {
        Redirect::where('id', $r->id)->update(['hits' => DB::raw('hits + 1'), 'last_hit_at' => now()]);
    }

    /** Would following $to eventually come back to $from? */
    public function wouldLoop(string $from, string $to): bool
    {
        if (! str_starts_with($to, '/')) return false;
        $from = Redirect::normalise($from); $cur = Redirect::normalise($to);
        for ($i = 0; $i < self::MAX_HOPS + 1; $i++) {
            if ($cur === $from) return true;
            $r = Redirect::where('from_path', $cur)->where('is_active', true)->first();
            if (! $r || ! str_starts_with($r->to_url, '/')) return false;
            $cur = Redirect::normalise($r->to_url);
        }

        return true;
    }

    /** Does this path already belong to a real page? Then a redirect would never run. */
    public function pathExists(string $path): bool
    {
        try {
            $req = Request::create($path, 'GET');
            $route = Route::getRoutes()->match($req);
            if ($route->getName() === 'page.show' || $route->uri() === '{any?}') return false;
        } catch (\Throwable $e) {
            return false;
        }

        return true;
    }

    /** A slug changed: keep the old address working. Also repoints older redirects so chains stay short. */
    public function remember(string $oldPath, string $newPath, string $note = ''): void
    {
        $old = Redirect::normalise($oldPath); $new = Redirect::normalise($newPath);
        if ($old === $new) return;
        Redirect::where('from_path', $new)->where('source', 'auto')->delete();        // the new address is live again: drop any redirect away from it
        Redirect::where('to_url', $oldPath)->update(['to_url' => $newPath]);
        Redirect::updateOrCreate(['from_path' => $old], ['to_url' => $newPath, 'status_code' => 301, 'is_active' => true, 'source' => 'auto', 'note' => $note ?: 'Address changed']);
    }
}
