<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request, InventoryService $inventory)
    {
        $to = $request->filled('to') ? Carbon::parse($request->query('to'))->endOfDay() : now()->endOfDay();
        $from = $request->filled('from') ? Carbon::parse($request->query('from'))->startOfDay() : now()->subDays(29)->startOfDay();

        $orders = Order::whereBetween('placed_at', [$from, $to]);
        $valid = (clone $orders)->whereNotIn('status', ['cancelled', 'returned']);

        $stats = [
            'revenue' => (int) (clone $valid)->sum('total'),
            'orders' => (clone $orders)->count(),
            'pending' => (clone $orders)->where('status', 'pending')->count(),
            'completed' => (clone $orders)->where('status', 'delivered')->count(),
            'cancelled' => (clone $orders)->where('status', 'cancelled')->count(),
            'aov' => (int) round((clone $valid)->avg('total') ?? 0),
            'customers' => User::where('role', 'customer')->count(),
            'new_customers' => User::where('role', 'customer')->whereBetween('created_at', [$from, $to])->count(),
        ];

        $daily = (clone $valid)->selectRaw('date(placed_at) d, sum(total) revenue, count(*) orders')->groupBy('d')->orderBy('d')->get()->keyBy('d');
        $trend = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $k = $d->toDateString();
            $trend[] = ['date' => $k, 'revenue' => (int) ($daily[$k]->revenue ?? 0), 'orders' => (int) ($daily[$k]->orders ?? 0)];
        }

        $best = OrderItem::select('product_id', 'name', DB::raw('sum(quantity) qty'), DB::raw('sum(total) revenue'))
            ->whereHas('order', fn ($o) => $o->whereBetween('placed_at', [$from, $to])->whereNotIn('status', ['cancelled', 'returned']))
            ->groupBy('product_id', 'name')->orderByDesc('qty')->limit(6)->get();

        $recent = Order::latest('placed_at')->limit(8)->get();
        $low = $inventory->lowStockVariants(8);
        $inv = [
            'units' => (int) ProductVariant::where('is_active', true)->sum('stock'),
            'low' => ProductVariant::where('is_active', true)->where('stock', '>', 0)->whereColumn('stock', '<=', 'low_stock_threshold')->count(),
            'out' => ProductVariant::where('is_active', true)->where('stock', '<=', 0)->count(),
        ];

        return view('admin.dashboard', compact('stats', 'trend', 'best', 'recent', 'low', 'inv', 'from', 'to'));
    }
}
