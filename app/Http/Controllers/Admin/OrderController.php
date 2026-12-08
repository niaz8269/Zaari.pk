<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderService;
use App\Support\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function __construct(protected OrderService $orders) {}

    protected function filtered(Request $request)
    {
        $q = Order::query()->withCount('items');
        if ($s = trim((string) $request->query('q'))) {
            $q->where(fn ($w) => $w->where('number', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")->orWhere('customer_name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%"));
        }
        if ($st = $request->query('status')) $q->where('status', $st);
        if ($ps = $request->query('payment')) $q->where('payment_status', $ps);
        if ($pm = $request->query('method')) $q->where('payment_method', $pm);
        if ($f = $request->query('from')) $q->whereDate('placed_at', '>=', $f);
        if ($t = $request->query('to')) $q->whereDate('placed_at', '<=', $t);

        return $q->latest('placed_at');
    }

    public function index(Request $request)
    {
        $orders = $this->filtered($request)->paginate(25)->withQueryString();

        return view('admin.orders.index', compact('orders'));
    }

    public function show(Order $order)
    {
        $order->load('items.variant', 'histories.user', 'payments', 'user', 'returnRequests');

        return view('admin.orders.show', compact('order'));
    }

    public function update(Request $request, Order $order)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(config('zaari.order_statuses'))],
            'courier' => 'nullable|string|max:80',
            'tracking_number' => 'nullable|string|max:80',
            'admin_note' => 'nullable|string|max:2000',
            'note' => 'nullable|string|max:255',
        ]);
        // All or nothing: if the status change is refused, courier/tracking/note are not saved either.
        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($order, $data) {
                $order->update(['courier' => $data['courier'] ?? null, 'tracking_number' => $data['tracking_number'] ?? null, 'admin_note' => $data['admin_note'] ?? null]);
                $this->orders->changeStatus($order, $data['status'], auth()->id(), $data['note'] ?? null);
            });
        } catch (\DomainException $e) {
            return back()->withErrors(['status' => $e->getMessage()])->withInput();
        }
        Admin::log('order_updated', $order, "{$order->number} → {$data['status']}");

        return back()->with('status', 'Order updated.');
    }

    public function cancelRequest(Request $request, Order $order)
    {
        $data = $request->validate(['decision' => 'required|in:approve,decline']);
        abort_unless($order->cancel_requested_at, 404);
        try {
            if ($data['decision'] === 'approve') {
                $this->orders->changeStatus($order, 'cancelled', auth()->id(), 'Cancellation approved: '.($order->cancel_reason ?: 'customer request'));
            } else {
                $this->orders->declineCancellation($order, auth()->id());
            }
        } catch (\DomainException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }

        return back()->with('status', $data['decision'] === 'approve' ? 'Order cancelled and stock returned.' : 'Cancellation request declined.');
    }

    public function payment(Request $request, Order $order)
    {
        $data = $request->validate(['decision' => 'required|in:approve,reject', 'reference' => 'nullable|string|max:80']);
        $this->orders->verifyPayment($order, $data['decision'] === 'approve', auth()->id(), $data['reference'] ?? null);
        Admin::log('payment_'.$data['decision'], $order, $order->number);

        return back()->with('status', 'Payment '.($data['decision'] === 'approve' ? 'verified' : 'rejected').'.');
    }

    public function proof(Order $order)
    {
        $path = $order->payments()->whereNotNull('proof_path')->latest()->value('proof_path');
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    public function invoice(Order $order)
    {
        $order->load('items');

        return view('admin.orders.invoice', compact('order'));
    }

    public function export(Request $request)
    {
        $rows = $this->filtered($request)->get();

        return response()->streamDownload(function () use ($rows) {
            $o = fopen('php://output', 'w');
            fputcsv($o, ['number', 'placed_at', 'status', 'payment_method', 'payment_status', 'customer', 'phone', 'email', 'city', 'province', 'address', 'subtotal', 'discount', 'shipping', 'total', 'coupon', 'courier', 'tracking']);
            foreach ($rows as $r) {
                fputcsv($o, [$r->number, $r->placed_at, $r->status, $r->payment_method, $r->payment_status, $r->customer_name, $r->phone, $r->email, $r->ship_city, $r->ship_province, $r->ship_address, $r->subtotal, $r->discount, $r->shipping, $r->total, $r->coupon_code, $r->courier, $r->tracking_number]);
            }
            fclose($o);
        }, 'zaari-orders-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
    }
}
