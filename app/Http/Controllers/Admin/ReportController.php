<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ReturnRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Sales reports for a date range, each table also downloadable as CSV. Cancelled and returned orders are excluded from revenue. */
class ReportController extends Controller
{
    protected function range(Request $r): array
    {
        $to = $r->filled('to') ? Carbon::parse($r->query('to'))->endOfDay() : now()->endOfDay();
        $from = $r->filled('from') ? Carbon::parse($r->query('from'))->startOfDay() : now()->subDays(29)->startOfDay();
        if ($from->gt($to)) [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];

        return [$from, $to];
    }

    protected function datasets(Carbon $from, Carbon $to): array
    {
        $valid = fn () => DB::table('orders')->whereBetween('placed_at', [$from, $to])->whereNotIn('status', ['cancelled', 'returned']);
        $lines = fn () => DB::table('order_items as oi')->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->whereBetween('o.placed_at', [$from, $to])->whereNotIn('o.status', ['cancelled', 'returned']);
        $money = fn ($n) => (int) $n;

        $methods = config('zaari.payment_methods');

        return [
            'day' => ['title' => 'Sales by day', 'headers' => ['Date', 'Orders', 'Revenue (Rs.)'],
                'rows' => $valid()->selectRaw('date(placed_at) d, count(*) n, sum(total) t')->groupBy('d')->orderBy('d')->get()->map(fn ($r) => [$r->d, $r->n, $money($r->t)])->all()],
            'category' => ['title' => 'Sales by category', 'headers' => ['Category', 'Units', 'Revenue (Rs.)'],
                'rows' => $lines()->leftJoin('products as p', 'p.id', '=', 'oi.product_id')->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
                    ->selectRaw("coalesce(c.name, 'Uncategorised') n, sum(oi.quantity) u, sum(oi.total) t")->groupBy('n')->orderByDesc('t')->get()->map(fn ($r) => [$r->n, (int) $r->u, $money($r->t)])->all()],
            'product' => ['title' => 'Top products', 'headers' => ['Product', 'SKU', 'Units', 'Revenue (Rs.)'],
                'rows' => $lines()->selectRaw('oi.name n, max(oi.sku) k, sum(oi.quantity) u, sum(oi.total) t')->groupBy('oi.product_id', 'oi.name')->orderByDesc('u')->limit(25)->get()->map(fn ($r) => [$r->n, $r->k, (int) $r->u, $money($r->t)])->all()],
            'payment' => ['title' => 'By payment method', 'headers' => ['Method', 'Orders', 'Revenue (Rs.)', 'Paid (Rs.)'],
                'rows' => $valid()->selectRaw("payment_method m, count(*) n, sum(total) t, sum(case when payment_status = 'paid' then total else 0 end) p")->groupBy('m')->orderByDesc('t')->get()->map(fn ($r) => [(is_array($methods[$r->m] ?? null) ? $methods[$r->m]['label'] : ($methods[$r->m] ?? $r->m)), $r->n, $money($r->t), $money($r->p)])->all()],
            'city' => ['title' => 'By city', 'headers' => ['City', 'Province', 'Orders', 'Revenue (Rs.)'],
                'rows' => $valid()->selectRaw('ship_city c, ship_province p, count(*) n, sum(total) t')->groupBy('c', 'p')->orderByDesc('t')->limit(25)->get()->map(fn ($r) => [$r->c, $r->p, $r->n, $money($r->t)])->all()],
            'status' => ['title' => 'Orders by status', 'headers' => ['Status', 'Orders', 'Value (Rs.)'],
                'rows' => DB::table('orders')->whereBetween('placed_at', [$from, $to])->selectRaw('status s, count(*) n, sum(total) t')->groupBy('s')->orderByDesc('n')->get()->map(fn ($r) => [ucfirst($r->s), $r->n, $money($r->t)])->all()],
            'coupon' => ['title' => 'Coupons used', 'headers' => ['Code', 'Orders', 'Discount given (Rs.)'],
                'rows' => $valid()->whereNotNull('coupon_code')->selectRaw('coupon_code c, count(*) n, sum(discount) d')->groupBy('c')->orderByDesc('d')->get()->map(fn ($r) => [$r->c, $r->n, $money($r->d)])->all()],
            'returns' => ['title' => 'Returns and exchanges', 'headers' => ['Type', 'Status', 'Requests'],
                'rows' => ReturnRequest::whereBetween('created_at', [$from, $to])->selectRaw('type, status, count(*) n')->groupBy('type', 'status')->get()->map(fn ($r) => [ucfirst($r->type), ucfirst($r->status), $r->n])->all()],
        ];
    }

    public function index(Request $request)
    {
        [$from, $to] = $this->range($request);
        $datasets = $this->datasets($from, $to);
        $o = DB::table('orders')->whereBetween('placed_at', [$from, $to])->whereNotIn('status', ['cancelled', 'returned']);
        $totals = [
            'orders' => (clone $o)->count(),
            'revenue' => (int) (clone $o)->sum('total'),
            'aov' => (int) round((clone $o)->avg('total') ?? 0),
            'discounts' => (int) (clone $o)->sum('discount'),
            'units' => (int) DB::table('order_items as oi')->join('orders as o', 'o.id', '=', 'oi.order_id')->whereBetween('o.placed_at', [$from, $to])->whereNotIn('o.status', ['cancelled', 'returned'])->sum('oi.quantity'),
            'repeat' => (int) DB::table('orders')->whereBetween('placed_at', [$from, $to])->whereNotIn('status', ['cancelled', 'returned'])->whereNotNull('user_id')->distinct()->count('user_id'),
        ];

        return view('admin.reports', compact('datasets', 'totals', 'from', 'to'));
    }

    public function export(Request $request, string $key)
    {
        [$from, $to] = $this->range($request);
        $sets = $this->datasets($from, $to);
        abort_unless(isset($sets[$key]), 404);
        $set = $sets[$key];

        return response()->streamDownload(function () use ($set) {
            $o = fopen('php://output', 'w');
            fwrite($o, "\xEF\xBB\xBF");
            fputcsv($o, $set['headers']);
            foreach ($set['rows'] as $row) {
                // spreadsheet formula guard for text cells
                fputcsv($o, array_map(fn ($c) => is_string($c) && preg_match('/^[=+\-@]/', $c) ? "'".$c : $c, $row));
            }
            fclose($o);
        }, 'zaari-report-'.$key.'-'.$from->toDateString().'_'.$to->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }
}
