<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ReturnRequest;
use App\Services\InventoryService;
use App\Support\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ReturnController extends Controller
{
    public function index(Request $request)
    {
        $q = ReturnRequest::with('order', 'items.orderItem')->latest();
        if ($s = $request->query('status')) $q->where('status', $s);
        $requests = $q->paginate(25)->withQueryString();

        return view('admin.returns.index', compact('requests'));
    }

    public function show(ReturnRequest $return)
    {
        $return->load('order.items', 'items.orderItem', 'items.exchangeVariant.product', 'user');

        return view('admin.returns.show', compact('return'));
    }

    public function photo(ReturnRequest $return, int $n)
    {
        $path = ($return->photos ?? [])[$n] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    public function update(Request $request, ReturnRequest $return, InventoryService $inventory)
    {
        $data = $request->validate([
            'status' => 'required|in:requested,approved,rejected,received,completed',
            'admin_note' => 'nullable|string|max:1000',
            'refund_amount' => 'nullable|integer|min:0',
            'restock' => 'nullable|boolean',
        ]);

        foreach ((array) $request->input('exchange', []) as $itemId => $variantId) {
            $return->items()->where('id', $itemId)->update(['exchange_variant_id' => $variantId ?: null]);
        }

        DB::transaction(function () use ($return, $data, $inventory, $request) {
            $return->refresh();
            $completing = $data['status'] === 'completed' && $return->status !== 'completed';
            if ($completing) {
                foreach ($return->items()->with('orderItem')->get() as $it) {
                    // returned goods go back on the shelf if they are resellable
                    if ($request->boolean('restock', true) && $it->orderItem->product_variant_id) {
                        $inventory->adjust($it->orderItem->product_variant_id, $it->quantity, 'return_restock', $return->number, auth()->id(), 'Return/exchange restock');
                    }
                    // exchange: send out the replacement size
                    if ($return->type === 'exchange' && $it->exchange_variant_id) {
                        $inventory->adjust($it->exchange_variant_id, -$it->quantity, 'sale', $return->number, auth()->id(), 'Exchange replacement');
                    }
                }
                if ($return->type === 'return' && ! empty($data['refund_amount'])) {
                    $return->order->update(['payment_status' => 'refunded']);
                }
            }
            $return->update(['status' => $data['status'], 'admin_note' => $data['admin_note'] ?? null, 'refund_amount' => $data['refund_amount'] ?? $return->refund_amount]);
        });
        Admin::log('return_'.$data['status'], $return, $return->number);

        return back()->with('status', 'Request updated.');
    }
}
