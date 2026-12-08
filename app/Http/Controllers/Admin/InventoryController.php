<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use App\Services\InventoryService;
use App\Support\Admin;
use Illuminate\Http\Request;

class InventoryController extends Controller
{
    public function __construct(protected InventoryService $inventory) {}

    protected function query(Request $request)
    {
        $q = ProductVariant::with('product', 'optionValues.type')->whereHas('product');
        if ($s = trim((string) $request->query('q'))) {
            $q->where(fn ($w) => $w->where('sku', 'like', "%{$s}%")->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$s}%")->orWhere('sku', 'like', "%{$s}%")));
        }
        match ($request->query('filter')) {
            'low' => $q->where('stock', '>', 0)->whereColumn('stock', '<=', 'low_stock_threshold'),
            'out' => $q->where('stock', '<=', 0),
            default => null,
        };

        return $q->orderBy('product_id')->orderBy('id');
    }

    public function index(Request $request)
    {
        $variants = $this->query($request)->paginate(40)->withQueryString();
        $totals = ['units' => (int) ProductVariant::sum('stock'), 'low' => ProductVariant::where('stock', '>', 0)->whereColumn('stock', '<=', 'low_stock_threshold')->count(), 'out' => ProductVariant::where('stock', '<=', 0)->count()];

        return view('admin.inventory.index', compact('variants', 'totals'));
    }

    /** Bulk update: stock[variantId] = absolute quantity. */
    public function bulk(Request $request)
    {
        $data = $request->validate(['stock' => 'required|array', 'stock.*' => 'nullable|integer|min:0|max:100000', 'note' => 'nullable|string|max:200']);
        $n = 0;
        foreach ($data['stock'] as $id => $qty) {
            if ($qty === null || $qty === '') continue;
            if ($this->inventory->setStock((int) $id, (int) $qty, 'adjustment', auth()->id(), $data['note'] ?? 'Bulk update')) $n++;
        }
        Admin::log('stock_bulk', null, "{$n} variants updated");

        return back()->with('status', "{$n} stock levels updated.");
    }

    public function adjust(Request $request, ProductVariant $variant)
    {
        $data = $request->validate(['change' => 'required|integer|not_in:0', 'note' => 'required|string|max:200']);
        try {
            $this->inventory->adjust($variant->id, (int) $data['change'], 'adjustment', null, auth()->id(), $data['note']);
        } catch (\DomainException $e) {
            return back()->withErrors(['change' => $e->getMessage()]);
        }
        Admin::log('stock_adjust', $variant, "{$variant->sku} {$data['change']}");

        return back()->with('status', 'Stock adjusted.');
    }

    public function history(Request $request)
    {
        $q = InventoryMovement::with('variant.product', 'user')->latest('id');
        if ($v = $request->query('variant')) $q->where('product_variant_id', $v);
        if ($t = $request->query('type')) $q->where('type', $t);
        $movements = $q->paginate(40)->withQueryString();

        return view('admin.inventory.history', compact('movements'));
    }

    public function export(Request $request)
    {
        $rows = $this->query($request)->get();

        return response()->streamDownload(function () use ($rows) {
            $o = fopen('php://output', 'w');
            fputcsv($o, ['product', 'product_sku', 'variant_sku', 'size', 'color', 'stock', 'low_stock_threshold', 'active']);
            foreach ($rows as $v) fputcsv($o, [$v->product->name, $v->product->sku, $v->sku, $v->size, $v->color, $v->stock, $v->low_stock_threshold, (int) $v->is_active]);
            fclose($o);
        }, 'zaari-stock-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
    }
}
