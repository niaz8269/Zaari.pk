<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Support\Admin;
use App\Models\Order;
use App\Services\CartService;
use App\Services\OrderService;
use App\Services\ShippingService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CheckoutController extends Controller
{
    public function __construct(
        protected CartService $carts,
        protected ShippingService $shipping,
        protected OrderService $orders,
    ) {}

    protected function methods(): array
    {
        $m = [];
        if (Setting::get('cod_enabled', 1)) $m['cod'] = ['label' => 'Cash on Delivery', 'hint' => 'Pay in cash when your order arrives.'];
        if (Setting::get('bank_transfer_enabled', 1)) $m['bank_transfer'] = ['label' => 'Bank Transfer', 'hint' => 'Transfer to our account; we dispatch after verifying your receipt.'];

        return $m;
    }

    public function show(Request $request)
    {
        $summary = $this->carts->summary(old('ship_province'), old('ship_city'), old('payment_method', 'cod'));
        if (! $summary['lines']) return redirect()->route('cart.index')->with('status', 'Your bag is empty.');

        $user = auth()->user();
        $addresses = $user ? $user->addresses()->orderByDesc('is_default')->get() : collect();
        $default = $addresses->first();
        $prefill = [
            'customer_name' => $user?->name, 'email' => $user?->email, 'phone' => $user?->phone,
            'ship_province' => $default?->province, 'ship_city' => $default?->city,
            'ship_address' => $default?->address, 'ship_postal_code' => $default?->postal_code,
        ];
        $provinces = config('zaari.provinces');
        $methods = $this->methods();

        $idem = old('idempotency_key') ?: (string) \Illuminate\Support\Str::uuid();

        return view('shop.checkout', compact('summary', 'prefill', 'provinces', 'methods', 'addresses', 'idem'));
    }

    public function quote(Request $request)
    {
        $s = $this->carts->summary($request->query('province'), $request->query('city'), $request->query('method'));

        return response()->json([
            'shipping' => $s['shipping'], 'shipping_text' => $s['shipping'] ? pkr($s['shipping']) : 'Free',
            'eta' => $this->shipping->etaText($s['shipping_quote']),
            'cod_fee' => $s['cod_fee'], 'discount' => $s['discount'], 'coupon' => $s['coupon'], 'total' => $s['total'], 'total_text' => pkr($s['total']),
        ]);
    }

    public function place(Request $request)
    {
        $data = $request->validate([
            'customer_name' => 'required|string|min:2|max:100',
            'email' => 'nullable|email|max:190',
            'phone' => ['required', new \App\Rules\PakistaniMobile],
            'ship_name' => 'nullable|string|max:100',
            'ship_phone' => ['nullable', new \App\Rules\PakistaniMobile],
            'ship_province' => ['required', Rule::in(array_keys(config('zaari.provinces')))],
            'ship_city' => 'required|string|min:2|max:80',
            'ship_address' => 'required|string|min:8|max:500',
            'ship_postal_code' => 'nullable|string|max:10',
            'payment_method' => ['required', Rule::in(array_keys($this->methods()))],
            'customer_note' => 'nullable|string|max:500',
            'save_address' => 'nullable|boolean',
            'marketing_consent' => 'nullable|boolean',
            'terms' => 'accepted',
            'idempotency_key' => 'nullable|string|max:64',
        ], [
            'phone.regex' => 'Enter a valid Pakistani mobile number, e.g. 0300 1234567.',
            'ship_phone.regex' => 'Enter a valid Pakistani mobile number, e.g. 0300 1234567.',
            'terms.accepted' => 'Please accept the terms to place your order.',
        ]);

        $data['phone'] = self::normalizePhone($data['phone']);
        if (! empty($data['ship_phone'])) $data['ship_phone'] = self::normalizePhone($data['ship_phone']);
        try {
            $order = $this->orders->place($data, auth()->id());
        } catch (\DomainException $e) {
            return back()->withErrors(['checkout' => $e->getMessage()])->withInput();
        }

        session(['last_order' => $order->id]);

        return redirect()->route('order.thanks', $order->tracking_token);
    }

    /** Normalise any accepted Pakistani mobile format to 03XXXXXXXXX. */
    public static function normalizePhone(?string $phone): ?string
    {
        $d = preg_replace('/\D/', '', (string) $phone);
        if ($d === '') return null;
        if (str_starts_with($d, '0092')) $d = substr($d, 4);
        elseif (str_starts_with($d, '92') && strlen($d) === 12) $d = substr($d, 2);
        $d = ltrim($d, '0');

        return '0'.$d;
    }

    public function thanks(string $token)
    {
        $order = Order::where('tracking_token', $token)->with('items')->firstOrFail();

        $quote = $this->shipping->quote($order->ship_province, $order->ship_city, $order->subtotal);

        return view('shop.thanks', compact('order', 'quote'));
    }

    public function proof(Request $request, string $token)
    {
        $order = Order::where('tracking_token', $token)->where('payment_method', 'bank_transfer')->firstOrFail();
        $data = $request->validate([
            'reference' => 'nullable|string|max:80',
            'proof' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:4096',
        ]);
        $payment = $order->payments()->latest()->first();
        $payment?->update([
            'proof_path' => $request->file('proof')->store('payment-proofs', 'local'),
            'reference' => $data['reference'] ?? null,
            'status' => 'awaiting_verification',
        ]);
        if ($order->payment_status !== 'paid') $order->update(['payment_status' => 'awaiting_verification']);
        Admin::log('payment_proof', $order, $order->number);

        return back()->with('status', 'Thank you. We have received your receipt and will verify it shortly.');
    }

    public function lookup(Request $request)
    {
        if ($request->isMethod('post')) {
            $data = $request->validate(['number' => 'required|string|max:24', 'phone' => 'required|string|max:20']);
            $order = Order::where('number', strtoupper(trim($data['number'])))->where('phone', self::normalizePhone($data['phone']))->first();
            if (! $order) {
                return back()->withErrors(['number' => 'We could not find an order matching those details.'])->withInput();
            }

            return redirect()->route('order.track', $order->tracking_token);
        }

        return view('shop.track-lookup');
    }

    public function track(string $token)
    {
        $order = Order::where('tracking_token', $token)->with('items', 'histories')->firstOrFail();

        return view('shop.track', compact('order'));
    }
}
