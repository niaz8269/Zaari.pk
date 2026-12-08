<?php

namespace App\Http\Controllers;

use App\Models\Wishlist;
use App\Services\CartService;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function __construct(protected CartService $carts) {}

    protected function province(Request $r): ?string { return $r->query('province') ?: auth()->user()?->addresses()->where('is_default', true)->value('province'); }
    protected function city(Request $r): ?string { return $r->query('city') ?: auth()->user()?->addresses()->where('is_default', true)->value('city'); }

    protected function payload(Request $r): array
    {
        $s = $this->carts->summary($this->province($r), $this->city($r));
        return [
            'count' => $s['count'],
            'subtotal' => $s['subtotal'], 'subtotal_text' => pkr($s['subtotal']),
            'discount' => $s['discount'], 'shipping' => $s['shipping'],
            'total' => $s['total'], 'total_text' => pkr($s['total']),
            'has_problems' => $s['has_problems'],
            'coupon' => $s['coupon'], 'coupon_error' => $s['coupon_error'],
        ];
    }

    public function index(Request $request)
    {
        $summary = $this->carts->summary($this->province($request), $this->city($request));
        $recommended = \App\Models\Product::active()->with(['images', 'variants' => fn ($q) => $q->where('is_active', true), 'variants.optionValues.type', 'category'])
            ->where('is_best_seller', true)->inRandomOrder()->limit(4)->get();

        return view('shop.cart', compact('summary', 'recommended'));
    }

    public function drawer(Request $request)
    {
        return view('shop.cart-drawer', ['summary' => $this->carts->summary($this->province($request), $this->city($request))]);
    }

    public function add(Request $request)
    {
        $data = $request->validate(['variant_id' => 'required|integer', 'quantity' => 'nullable|integer|min:1|max:10', 'source' => 'nullable|in:showroom']);
        try {
            $this->carts->add((int) $data['variant_id'], (int) ($data['quantity'] ?? 1), $data['source'] ?? null);
        } catch (\DomainException $e) {
            return $this->fail($request, $e->getMessage());
        }

        return $this->ok($request, 'Added to your bag', true);
    }

    public function update(Request $request)
    {
        $data = $request->validate(['item_id' => 'required|integer', 'quantity' => 'required|integer|min:0|max:10']);
        try {
            $this->carts->update((int) $data['item_id'], (int) $data['quantity']);
        } catch (\DomainException $e) {
            return $this->fail($request, $e->getMessage());
        }

        return $this->ok($request, 'Bag updated');
    }

    public function remove(Request $request)
    {
        $data = $request->validate(['item_id' => 'required|integer']);
        $this->carts->remove((int) $data['item_id']);

        return $this->ok($request, 'Removed from bag');
    }

    public function coupon(Request $request)
    {
        $data = $request->validate(['code' => 'nullable|string|max:40']);
        try {
            $this->carts->applyCoupon($data['code'] ?? null);
        } catch (\DomainException $e) {
            return $this->fail($request, $e->getMessage(), 'coupon');
        }

        return $this->ok($request, $data['code'] ?? null ? 'Coupon applied' : 'Coupon removed');
    }

    public function wishlist(Request $request)
    {
        if (! auth()->check()) return redirect()->guest(route('login'))->with('status', 'Please sign in to view your wishlist.');
        $items = Wishlist::where('user_id', auth()->id())->with(['product.images', 'product.variants'])->latest()->get();

        $products = $items->pluck('product')->filter()->values();
        $wishIds = $products->pluck('id')->all();

        return view('shop.wishlist', compact('items', 'products', 'wishIds'));
    }

    public function wishlistToggle(Request $request)
    {
        if (! auth()->check()) {
            return response()->json(['message' => 'Please sign in to save items.', 'redirect' => route('login')], 401);
        }
        $data = $request->validate(['product_id' => 'required|integer|exists:products,id']);
        $w = Wishlist::where('user_id', auth()->id())->where('product_id', $data['product_id'])->first();
        if ($w) { $w->delete(); $active = false; }
        else { Wishlist::create(['user_id' => auth()->id(), 'product_id' => $data['product_id']]); $active = true; }

        return response()->json(['active' => $active, 'message' => $active ? 'Saved to wishlist' : 'Removed from wishlist']);
    }

    public function backInStock(Request $request)
    {
        $data = $request->validate(['variant_id' => 'required|integer|exists:product_variants,id', 'email' => 'required|email|max:190']);
        $v = \App\Models\ProductVariant::findOrFail($data['variant_id']);
        if ($v->stock > 0) return response()->json(['message' => 'This size is already in stock.'], 422);
        \App\Models\StockNotification::firstOrCreate(['product_variant_id' => $v->id, 'email' => strtolower($data['email'])]);

        return response()->json(['ok' => true, 'message' => 'Done. We will email you when it is back.']);
    }

    protected function ok(Request $request, string $message, bool $openCart = false)
    {
        if ($request->expectsJson()) {
            return response()->json(array_merge($this->payload($request), ['message' => $message, 'ok' => true]));
        }
        $r = redirect()->back()->with('status', $message);

        return $openCart ? $r->with('open_cart', true) : $r;
    }

    protected function fail(Request $request, string $message, string $key = 'cart')
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'ok' => false], 422);
        }

        return back()->withErrors([$key => $message]);
    }
}
