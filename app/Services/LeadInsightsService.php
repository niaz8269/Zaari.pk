<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\Order;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Demand intelligence. Everything here is what leads SAID they want (stated interest). Sales figures are shown
 * separately, from real orders, and are never mixed into the interest counts.
 */
class LeadInsightsService
{
    public function __construct(protected LeadConversionService $conversions) {}

    /** @return array{0: Carbon, 1: Carbon, 2: Carbon, 3: Carbon} from, to, previous from, previous to (same length) */
    public function range(?string $from, ?string $to): array
    {
        $to = $to ? Carbon::parse($to)->endOfDay() : now()->endOfDay();
        $from = $from ? Carbon::parse($from)->startOfDay() : $to->copy()->subDays(89)->startOfDay();
        if ($from->gt($to)) [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        $days = (int) $from->diffInDays($to) + 1;

        return [$from, $to, $from->copy()->subDays($days), $from->copy()->subSecond()];
    }

    protected function leadsBetween(Carbon $a, Carbon $b)
    {
        return Lead::query()->whereBetween('created_at', [$a, $b]);
    }

    /** Count of leads per value of one dimension, in a window. */
    protected function counts(string $dim, Carbon $a, Carbon $b): array
    {
        return match ($dim) {
            'size' => $this->leadsBetween($a, $b)->whereNotNull('size_uk')->selectRaw('size_uk k, count(*) n')->groupBy('size_uk')->pluck('n', 'k')->all(),
            'budget' => $this->leadsBetween($a, $b)->whereNotNull('budget_band')->selectRaw('budget_band k, count(*) n')->groupBy('budget_band')->pluck('n', 'k')->all(),
            'gender' => $this->leadsBetween($a, $b)->whereNotNull('gender')->selectRaw('gender k, count(*) n')->groupBy('gender')->pluck('n', 'k')->all(),
            'brand', 'category' => $this->joined($dim === 'brand' ? 'lead_brands' : 'lead_categories', $a, $b),
        };
    }

    protected function joined(string $table, Carbon $a, Carbon $b): array
    {
        return Lead::query()->whereBetween('leads.created_at', [$a, $b])->join("$table as j", 'j.lead_id', '=', 'leads.id')->select('j.key as k')->selectRaw('count(distinct leads.id) n')->groupBy('j.key')->pluck('n', 'k')->all();
    }

    /** Ranked rows with share of leads and change against the previous period of equal length. */
    protected function ranked(string $dim, array $labels, Carbon $a, Carbon $b, Carbon $pa, Carbon $pb, int $totalLeads): array
    {
        $now = $this->counts($dim, $a, $b); $prev = $this->counts($dim, $pa, $pb);
        $rows = [];
        foreach ($labels as $key => $label) {
            $n = (int) ($now[$key] ?? 0); $p = (int) ($prev[$key] ?? 0);
            $rows[] = ['key' => (string) $key, 'label' => $label, 'n' => $n, 'pct' => $totalLeads ? round($n * 100 / $totalLeads, 1) : 0.0, 'prev' => $p, 'change' => $p ? round(($n - $p) * 100 / $p, 0) : null];
        }
        usort($rows, fn ($x, $y) => [$y['n'], $x['label']] <=> [$x['n'], $y['label']]);

        return $rows;
    }

    public function demand(Carbon $a, Carbon $b, Carbon $pa, Carbon $pb): array
    {
        $total = $this->leadsBetween($a, $b)->count();
        $prevTotal = $this->leadsBetween($pa, $pb)->count();
        $sizeLabels = []; foreach (array_merge(config('leads.uk_sizes'), ['other']) as $s) $sizeLabels[$s] = $s === 'other' ? 'Other / not sure' : "UK $s";
        $budgetLabels = collect(config('leads.budgets'))->map(fn ($x) => $x['label'])->all();
        $genderLabels = config('leads.genders');

        $out = [
            'total' => $total, 'prev_total' => $prevTotal,
            'sizes' => $this->ranked('size', $sizeLabels, $a, $b, $pa, $pb, $total),
            'brands' => $this->ranked('brand', config('leads.brands'), $a, $b, $pa, $pb, $total),
            'categories' => $this->ranked('category', config('leads.categories'), $a, $b, $pa, $pb, $total),
            'budgets' => $this->ranked('budget', $budgetLabels, $a, $b, $pa, $pb, $total),
            'genders' => $this->ranked('gender', $genderLabels, $a, $b, $pa, $pb, $total),
            'weekly' => $this->weekly($a, $b),
            'sales_by_brand' => $this->salesByBrand($a, $b),
            'gaps' => $this->gaps(),
        ];
        $out['sentences'] = $this->sentences($out);

        return $out;
    }

    /** New leads per week across the range. */
    protected function weekly(Carbon $a, Carbon $b): array
    {
        $rows = []; $cursor = $a->copy()->startOfWeek();
        while ($cursor->lte($b)) { $end = $cursor->copy()->endOfWeek(); $rows[$cursor->toDateString()] = $this->leadsBetween(max($cursor, $a), min($end, $b))->count(); $cursor = $cursor->copy()->addWeek(); }

        return $rows;
    }

    /** Units actually sold (not cancelled or returned) per brand slug in the window. Real sales, separate from interest. */
    protected function salesByBrand(Carbon $a, Carbon $b): array
    {
        $rows = DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')->join('products as p', 'p.id', '=', 'i.product_id')
            ->whereBetween('o.created_at', [$a, $b])->whereNotIn('o.status', LeadConversionService::NOT_COUNTED)->whereNotNull('p.brand')
            ->selectRaw('p.brand b, sum(i.quantity) n')->groupBy('p.brand')->get();
        $out = [];
        foreach ($rows as $r) { $k = Str::slug($r->b); $k = array_key_exists($k, config('leads.brands')) ? $k : 'other'; $out[$k] = ($out[$k] ?? 0) + (int) $r->n; }

        return $out;
    }

    /** In-stock units on the shop by UK size and by brand, from active products. */
    protected function stock(): array
    {
        $eu = array_flip(config('leads.uk_to_eu'));
        $rows = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('pairs as pr', 'pr.product_id', '=', 'p.id')
            ->leftJoin('option_value_product_variant as ov', 'ov.product_variant_id', '=', 'v.id')
            ->leftJoin('option_values as o', 'o.id', '=', 'ov.option_value_id')
            ->leftJoin('option_types as t', function ($j) { $j->on('t.id', '=', 'o.option_type_id')->where('t.slug', '=', 'size'); })
            ->where('v.is_active', true)->where('v.stock', '>', 0)->where('p.status', 'active')->whereNull('p.deleted_at')
            ->select('p.id as pid', 'p.brand', 'v.id as vid', 'v.stock', 't.id as tid', 'o.value as size', 'pr.size_system')->get();
        $bySize = []; $byBrand = [];
        foreach ($rows as $r) {
            if ($r->tid && $r->size !== null) {
                $uk = ($r->size_system === 'UK' && in_array($r->size, config('leads.uk_sizes'), true)) ? $r->size : (($r->size_system !== 'US' && ctype_digit((string) $r->size) && isset($eu[(int) $r->size])) ? (string) $eu[(int) $r->size] : null);
                if ($uk !== null) $bySize[$uk] = ($bySize[$uk] ?? 0) + (int) $r->stock;
            }
            $k = Str::slug((string) $r->brand); $k = array_key_exists($k, config('leads.brands')) && $k !== 'other' ? $k : 'other';
            $byBrand[$k] = ($byBrand[$k] ?? 0) + (int) $r->stock;
        }

        return ['size' => $bySize, 'brand' => $byBrand];
    }

    /** Demand vs shelf right now: leads still waiting (not converted, not opted out of interest) against units in stock. */
    public function gaps(): array
    {
        $stock = $this->stock();
        $waiting = Lead::query()->whereNotIn('status', array_merge(config('leads.match_excluded_statuses'), ['converted']));
        $bySize = (clone $waiting)->whereNotNull('size_uk')->selectRaw('size_uk k, count(*) n')->groupBy('size_uk')->pluck('n', 'k')->all();
        $byBrand = Lead::query()->whereNotIn('status', array_merge(config('leads.match_excluded_statuses'), ['converted']))->join('lead_brands as j', 'j.lead_id', '=', 'leads.id')->where('j.key', '!=', 'other')->select('j.key as k')->selectRaw('count(distinct leads.id) n')->groupBy('j.key')->pluck('n', 'k')->all();

        $rows = ['sizes' => [], 'brands' => []];
        foreach ($bySize as $k => $n) { if ($k === 'other') continue; $u = $stock['size'][$k] ?? 0; $rows['sizes'][] = ['key' => (string) $k, 'label' => "UK $k", 'waiting' => (int) $n, 'in_stock' => $u, 'gap' => max(0, $n - $u)]; }
        foreach ($byBrand as $k => $n) { $u = $stock['brand'][$k] ?? 0; $rows['brands'][] = ['key' => $k, 'label' => config("leads.brands.$k") ?? $k, 'waiting' => (int) $n, 'in_stock' => $u, 'gap' => max(0, $n - $u)]; }
        foreach (['sizes', 'brands'] as $g) usort($rows[$g], fn ($x, $y) => [$y['gap'], $x['label']] <=> [$x['gap'], $y['label']]);

        return $rows;
    }

    protected function sentences(array $d): array
    {
        $s = [];
        if (! $d['total']) return ["No leads signed up in this period, so there is nothing to compare yet."];
        $top = fn (array $rows) => ($rows && $rows[0]['n'] > 0) ? $rows[0] : null;
        if ($r = $top($d['sizes'])) $s[] = "{$r['label']} is the most requested size ({$r['n']} of {$d['total']} leads, {$r['pct']}%).";
        if ($r = $top($d['brands'])) $s[] = "{$r['label']} is the most requested brand ({$r['n']} leads).";
        if ($r = $top($d['budgets'])) $s[] = "The most common budget is {$r['label']} ({$r['n']} leads, {$r['pct']}%).";
        if ($r = $top($d['categories'])) $s[] = "{$r['label']} is the most requested category ({$r['n']} leads).";
        foreach (['categories' => 'category', 'brands' => 'brand', 'sizes' => 'size'] as $k => $word) {
            $movers = array_filter($d[$k], fn ($x) => $x['prev'] >= 3 && $x['n'] >= 3 && $x['change'] !== null);
            usort($movers, fn ($x, $y) => abs($y['change']) <=> abs($x['change']));
            if ($m = ($movers[0] ?? null)) if (abs($m['change']) >= 20) $s[] = "Interest in {$m['label']} ({$word}) is ".($m['change'] > 0 ? 'up' : 'down').' '.abs($m['change']).'% on the previous period ('.$m['prev'].' → '.$m['n'].' leads).';
        }
        if ($g = ($d['gaps']['sizes'][0] ?? null)) if ($g['gap'] > 0) $s[] = "{$g['label']} has the biggest shortfall: {$g['waiting']} leads are waiting and {$g['in_stock']} unit(s) are in stock.";

        return $s;
    }

    // ---------------- conversion ----------------

    /** Cohort: leads who signed up in the window and what they have done since (as of now). */
    public function conversion(Carbon $a, Carbon $b): array
    {
        $leads = $this->leadsBetween($a, $b)->with('brands')->get();
        $rows = [];
        $revenue = []; $days = [];
        foreach ($leads as $l) {
            if (! $l->first_order_id) continue;
            $st = $this->conversions->stats($l);
            $revenue[$l->id] = $st['spend']; $days[$l->id] = $st['days'];
        }
        $make = function (callable $keyOf, array $labels = []) use ($leads, $revenue) {
            $g = [];
            foreach ($leads as $l) foreach ((array) $keyOf($l) as $k) {
                $g[$k] ??= ['key' => $k, 'label' => $labels[$k] ?? $k, 'leads' => 0, 'converted' => 0, 'rate' => 0.0, 'revenue' => 0];
                $g[$k]['leads']++;
                if ($l->first_order_id) { $g[$k]['converted']++; $g[$k]['revenue'] += $revenue[$l->id] ?? 0; }
            }
            foreach ($g as &$r) $r['rate'] = $r['leads'] ? round($r['converted'] * 100 / $r['leads'], 1) : 0.0;
            usort($g, fn ($x, $y) => [$y['leads'], $x['label']] <=> [$x['leads'], $y['label']]);

            return array_values($g);
        };
        $converted = $leads->filter(fn ($l) => $l->first_order_id);
        $overall = ['leads' => $leads->count(), 'converted' => $converted->count(), 'revenue' => array_sum($revenue), 'by_account' => $converted->where('conversion_basis', 'account')->count(), 'by_phone' => $converted->where('conversion_basis', 'phone')->count(),
            'with_account' => $leads->whereNotNull('user_id')->count(), 'contacted' => $leads->whereNotNull('last_contacted_at')->count(), 'avg_days' => $days ? round(array_sum($days) / count($days), 1) : null];
        $overall['rate'] = $overall['leads'] ? round($overall['converted'] * 100 / $overall['leads'], 1) : 0.0;

        return [
            'overall' => $overall,
            'source' => $make(fn ($l) => $l->source ?: '(unknown)'),
            'campaign' => $make(fn ($l) => $l->utm_campaign ?: '(none)'),
            'brand' => $make(fn ($l) => $l->brands->count() ? $l->brands->pluck('key')->all() : ['(none)'], config('leads.brands') + ['(none)' => 'No brand chosen']),
            'budget' => $make(fn ($l) => $l->budget_band ?: '(none)', collect(config('leads.budgets'))->map(fn ($x) => $x['label'])->all() + ['(none)' => 'No budget chosen']),
        ];
    }
}
