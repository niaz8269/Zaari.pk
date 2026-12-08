<?php

namespace App\Services;

use App\Models\Lead;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;

/** One place that turns filters into a lead query: used by the list, exports, counts and campaigns. */
class LeadSegmentService
{
    public const KEYS = ['q', 'status', 'assigned', 'size', 'brand', 'category', 'budget', 'tier', 'gender', 'source', 'campaign', 'consent', 'from', 'to', 'follow_up', 'linked'];

    /** Values may be scalars or arrays; within one filter any value may match (OR), different filters must all match (AND). */
    public function apply(Builder $q, array $f): Builder
    {
        $list = fn ($k) => array_values(array_filter((array) ($f[$k] ?? []), fn ($v) => $v !== null && $v !== ''));

        if (($s = trim((string) ($f['q'] ?? ''))) !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%';
            $digits = preg_replace('/\D/', '', $s);
            $q->where(function ($w) use ($like, $digits, $s) {
                $w->where('name', 'like', $like)->orWhere('lead_code', 'like', $like);
                if (preg_match('/^ld-?\d+$/i', $s)) { /* a lead ID: match the code only */ }
                elseif (strlen($digits) >= 4) $w->orWhere('phone_e164', 'like', '%'.ltrim($digits, '0').'%');
                elseif ($s !== '' && ctype_digit($s)) $w->orWhere('phone_e164', 'like', '%'.$s.'%');
            });
        }
        if ($v = $list('status')) $q->whereIn('status', $v);
        if ($v = $list('assigned')) $q->where(fn ($w) => $w->whereIn('assigned_to', array_filter($v, 'is_numeric'))->when(in_array('none', $v, true), fn ($x) => $x->orWhereNull('assigned_to')));
        if ($v = $list('size')) $q->whereIn('size_uk', $v);
        if ($v = $list('brand')) $q->whereHas('brands', fn ($b) => $b->whereIn('key', $v));
        if ($v = $list('category')) $q->whereHas('categories', fn ($c) => $c->whereIn('key', $v));
        if ($v = $list('budget')) $q->whereIn('budget_band', $v);
        if ($v = $list('tier')) {
            $bands = collect(config('leads.budgets'))->filter(fn ($b) => in_array($b['tier'], $v, true))->keys()->all();
            $q->whereIn('budget_band', $bands ?: ['-']);
        }
        if ($v = $list('gender')) {
            // Someone who wants "both" is also interested in men's and women's.
            $q->where(fn ($w) => $w->whereIn('gender', array_merge($v, in_array('both', $v, true) ? [] : ['both'])));
        }
        if ($v = $list('source')) $q->whereIn('source', $v);
        if ($v = $list('campaign')) $q->whereIn('utm_campaign', $v);

        match ($f['consent'] ?? null) {
            'yes' => $q->where('marketing_consent', true)->whereNull('opted_out_at'),
            'no' => $q->where(fn ($w) => $w->where('marketing_consent', false)->orWhereNotNull('opted_out_at')),
            'opted_out' => $q->whereNotNull('opted_out_at'),
            default => null,
        };
        if (! empty($f['from'])) $q->whereDate('created_at', '>=', $f['from']);
        if (! empty($f['to'])) $q->whereDate('created_at', '<=', $f['to']);
        match ($f['follow_up'] ?? null) {
            'due' => $q->whereNotNull('next_follow_up_at')->where('next_follow_up_at', '<=', now()->endOfDay()),
            'set' => $q->whereNotNull('next_follow_up_at'),
            default => null,
        };
        match ($f['linked'] ?? null) {
            'yes' => $q->whereNotNull('user_id'),
            'no' => $q->whereNull('user_id'),
            default => null,
        };

        return $q;
    }

    /** Only the filter keys that carry a value (for saved segments and links). */
    public function clean(array $input): array
    {
        $out = [];
        foreach (self::KEYS as $k) {
            $v = $input[$k] ?? null;
            if (is_array($v)) $v = array_values(array_filter($v, fn ($x) => $x !== null && $x !== ''));
            if ($v !== null && $v !== '' && $v !== []) $out[$k] = $v;
        }

        return $out;
    }

    /** Dashboard figures. */
    public function overview(): array
    {
        $by = Lead::selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status')->all();
        $now = now();

        return [
            'total' => array_sum($by), 'by_status' => $by,
            'today' => Lead::where('created_at', '>=', $now->copy()->startOfDay())->count(),
            'month' => Lead::where('created_at', '>=', $now->copy()->startOfMonth())->count(),
            'marketing' => Lead::where('marketing_consent', true)->whereNull('opted_out_at')->count(),
            'follow_up_due' => Lead::whereNotNull('next_follow_up_at')->where('next_follow_up_at', '<=', $now->copy()->endOfDay())->whereNotIn('status', ['converted', 'not_interested', 'inactive'])->count(),
        ];
    }

    /** Ready-made segments with live counts: by size, brand, budget tier, category and gender. Each row carries the filter that reproduces it. */
    public function breakdown(): array
    {
        $bySize = Lead::whereNotNull('size_uk')->selectRaw('size_uk, count(*) n')->groupBy('size_uk')->pluck('n', 'size_uk')->all();
        $main = ['6', '7', '8', '9', '10'];
        $sizes = [];
        foreach ($main as $s) $sizes[] = ['label' => "UK $s customers", 'n' => $bySize[$s] ?? 0, 'filter' => ['size' => [$s]]];
        $others = array_values(array_diff(array_merge(config('leads.uk_sizes'), ['other']), $main));
        $sizes[] = ['label' => 'Other sizes', 'n' => array_sum(array_intersect_key($bySize, array_flip($others))), 'filter' => ['size' => $others]];

        $joined = fn (string $table) => Lead::query()->join("$table as j", 'j.lead_id', '=', 'leads.id')->select('j.key as k')->selectRaw('count(distinct leads.id) n')->groupBy('j.key')->pluck('n', 'k')->all();
        $byBrand = $joined('lead_brands'); $byCat = $joined('lead_categories');
        $brands = []; foreach (config('leads.brands') as $k => $l) $brands[] = ['label' => $k === 'other' ? 'Other brand preferences' : "$l enthusiasts", 'n' => $byBrand[$k] ?? 0, 'filter' => ['brand' => [$k]]];
        $cats = []; foreach (config('leads.categories') as $k => $l) $cats[] = ['label' => $l.' buyers', 'n' => $byCat[$k] ?? 0, 'filter' => ['category' => [$k]]];

        $byBudget = Lead::whereNotNull('budget_band')->selectRaw('budget_band, count(*) n')->groupBy('budget_band')->pluck('n', 'budget_band')->all();
        $tiers = [];
        foreach (config('leads.budget_tiers') as $tier => $label) {
            $bands = collect(config('leads.budgets'))->filter(fn ($b) => $b['tier'] === $tier)->keys()->all();
            $tiers[] = ['label' => $label, 'n' => array_sum(array_intersect_key($byBudget, array_flip($bands))), 'filter' => ['tier' => [$tier]]];
        }

        $byGender = Lead::whereNotNull('gender')->selectRaw('gender, count(*) n')->groupBy('gender')->pluck('n', 'gender')->all();
        // Someone who wants "both" shops men's and women's, so they count in each (same rule as the gender filter).
        $genders = []; foreach (config('leads.genders') as $k => $l) $genders[] = ['label' => $k === 'both' ? 'Both' : $l.' (incl. both)', 'n' => ($byGender[$k] ?? 0) + ($k === 'both' ? 0 : ($byGender['both'] ?? 0)), 'filter' => ['gender' => [$k]]];

        return ['By shoe size' => $sizes, 'By brand' => $brands, 'By budget' => $tiers, 'By category' => $cats, 'By gender' => $genders];
    }
}
