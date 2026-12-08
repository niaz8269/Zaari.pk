<?php

namespace App\Services;

use App\Models\Category;
use App\Models\OptionValue;
use App\Models\Product;
use Illuminate\Support\Facades\Cache;

/**
 * Storefront search: matching (with plurals and several words), relevance order, and typo correction against the words
 * the shop really uses. Kept out of the controller so it can be tested and reused (suggestions, search page).
 */
class SearchService
{
    /** "sneakers" -> "sneaker", "heels" -> "heel": plural words still match singular product names. */
    public function stem(string $w): string
    {
        $w = mb_strtolower($w);
        if (mb_strlen($w) > 3 && str_ends_with($w, 'ies')) return mb_substr($w, 0, -3).'y';
        if (mb_strlen($w) > 3 && str_ends_with($w, 's') && ! str_ends_with($w, 'ss')) return mb_substr($w, 0, -1);

        return $w;
    }

    public function escapeLike(string $v): string
    {
        return '%'.str_replace(['%', '_'], ['\%', '\_'], $v).'%';
    }

    public function applySearch($q, string $term)
    {
        $words = array_values(array_filter(preg_split('/\s+/', $term)));
        $stems = array_map(fn ($w) => $this->stem($w), $words);
        $likes = array_values(array_unique([$this->escapeLike($term), $this->escapeLike(implode(' ', $stems))]));

        return $q->where(function ($w) use ($likes, $words, $stems) {
            foreach ($likes as $like) {
                $w->orWhere('name', 'like', $like)
                    ->orWhere('sku', 'like', $like)
                    ->orWhere('short_description', 'like', $like)
                    ->orWhereHas('category', fn ($c) => $c->where('name', 'like', $like))
                    ->orWhereHas('variants', fn ($v) => $v->where('sku', 'like', $like));
            }
            // every word must appear in the name, a colour/size/material value or the category ("black sneakers")
            if (count($words) > 1) {
                $w->orWhere(function ($all) use ($stems) {
                    foreach ($stems as $word) {
                        $wl = $this->escapeLike($word);
                        $all->where(fn ($x) => $x->where('name', 'like', $wl)
                            ->orWhereHas('category', fn ($c) => $c->where('name', 'like', $wl))
                            ->orWhereHas('variants.optionValues', fn ($o) => $o->where('value', 'like', $wl)));
                    }
                });
            }
        });
    }

    /** Best matches first: exact name, name starts with, name contains, SKU, everything else. */
    public function orderByRelevance($q, string $term): void
    {
        $t = mb_strtolower($term);
        $s = mb_strtolower(implode(' ', array_map(fn ($w) => $this->stem($w), preg_split('/\s+/', $term))));
        $q->orderByRaw('case when lower(products.name) = ? then 0 when lower(products.name) like ? or lower(products.name) like ? then 1 when lower(products.name) like ? or lower(products.name) like ? then 2 when lower(products.sku) like ? then 3 else 4 end',
            [$t, $t.'%', $s.'%', '%'.$t.'%', '%'.$s.'%', '%'.$t.'%']);
    }

    /** Words the shop actually uses (product names, categories, colours, materials), cached briefly. */
    public function vocabulary(): array
    {
        return Cache::remember('search.vocab', 600, function () {
            $texts = Product::active()->pluck('name')
                ->merge(Category::where('is_active', true)->pluck('name'))
                ->merge(OptionValue::whereHas('type', fn ($t) => $t->whereIn('slug', ['color', 'material']))->pluck('value'));
            $words = [];
            foreach ($texts as $t) {
                foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string) $t)) as $w) {
                    if (mb_strlen($w) >= 3) $words[$w] = true;
                }
            }

            return array_keys($words);
        });
    }

    /** Returns the query with each unknown word replaced by its closest known word, or null if nothing is close. */
    public function correctTerm(string $term): ?string
    {
        $vocab = $this->vocabulary();
        if (! $vocab) return null;
        $out = [];
        $changed = false;
        foreach (array_filter(preg_split('/\s+/', mb_strtolower($term))) as $w) {
            $stem = $this->stem($w);
            if (mb_strlen($w) < 3 || in_array($w, $vocab, true) || in_array($stem, $vocab, true)) { $out[] = $w; continue; }
            $best = null;
            $bestD = PHP_INT_MAX;
            foreach ($vocab as $v) {
                if (abs(strlen($v) - strlen($stem)) > 2) continue;
                $d = levenshtein($stem, $v);
                if ($d < $bestD || ($d === $bestD && similar_text($stem, $v) > similar_text($stem, (string) $best))) { $bestD = $d; $best = $v; }
            }
            $limit = strlen($stem) <= 4 ? 1 : 2;
            if ($best !== null && $bestD <= $limit) { $out[] = $best; $changed = true; } else { $out[] = $w; }
        }

        return $changed ? implode(' ', $out) : null;
    }
}
