<?php

namespace App\Http\Controllers;

use App\Models\Wishlist;
use App\Models\ProductVariant;
use App\Models\Address;
use App\Models\AdminActivityLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ReturnRequest;
use App\Models\Review;
use App\Models\Setting;
use App\Services\OrderService;
use App\Support\Admin;
use App\Support\Media;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AccountController extends Controller
{
    public function __construct(protected OrderService $orders) {}

    public function dashboard()
    {
        $user = auth()->user();
        $orders = $user->orders()->latest('placed_at')->limit(5)->get();
        $stats = [
            'orders' => $user->orders()->count(),
            'spent' => (int) $user->orders()->whereNotIn('status', ['cancelled', 'returned'])->sum('total'),
            'wishlist' => $user->wishlist()->count(),
        ];

        return view('account.dashboard', compact('user', 'orders', 'stats'));
    }

    public function orders()
    {
        $orders = auth()->user()->orders()->withCount('items')->latest('placed_at')->paginate(10);

        return view('account.orders', compact('orders'));
    }

    public function order(Order $order)
    {
        abort_unless($order->user_id === auth()->id(), 404);
        $order->load('items', 'histories', 'payments', 'returnRequests');
        $paymentMethods = config('zaari.payment_methods');
        $steps = ['pending', 'confirmed', 'processing', 'shipped', 'delivered'];

        return view('account.order', compact('order', 'paymentMethods', 'steps'));
    }

    public function cancel(Request $request, Order $order)
    {
        abort_unless($order->user_id === auth()->id(), 404);
        $data = $request->validate(['reason' => 'nullable|string|max:200']);
        try {
            $result = $this->orders->cancelOrRequest($order, auth()->id(), $data['reason'] ?? null);
        } catch (\DomainException $e) {
            return back()->withErrors(['cancel' => $e->getMessage()]);
        }

        return back()->with('status', $result === 'cancelled'
            ? 'Your order has been cancelled.'
            : 'Your cancellation request has been sent. We will confirm shortly, as your order may already be packed.');
    }

    public function profile() { return view('account.profile', ['user' => auth()->user()]); }

    public function updateProfile(Request $request)
    {
        $user = auth()->user();
        $data = $request->validate([
            'name' => 'required|string|min:2|max:120',
            'phone' => ['nullable', new \App\Rules\PakistaniMobile],
            'marketing_consent' => 'nullable|boolean',
        ]);
        $user->forceFill([
            'name' => $data['name'],
            'phone' => ! empty($data['phone']) ? CheckoutController::normalizePhone($data['phone']) : null,
            'marketing_consent' => $request->boolean('marketing_consent'),
        ])->save();
        Admin::log('profile_updated', $user, $user->email);

        return back()->with('status', 'Profile updated.');
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate(['current_password' => 'required|current_password', 'password' => ['required', 'confirmed', PasswordRule::min(8)]]);
        auth()->user()->forceFill(['password' => Hash::make($data['password']), 'remember_token' => Str::random(60)])->save();
        Admin::log('password_changed', auth()->user(), auth()->user()->email);

        return back()->with('status', 'Password changed.');
    }

    public function addresses()
    {
        return view('account.addresses', ['addresses' => auth()->user()->addresses()->orderByDesc('is_default')->latest()->get(), 'provinces' => config('zaari.provinces')]);
    }

    protected function addressRules(): array
    {
        return [
            'label' => 'nullable|string|max:40',
            'name' => 'required|string|min:2|max:120',
            'phone' => ['required', new \App\Rules\PakistaniMobile],
            'province' => ['required', Rule::in(array_keys(config('zaari.provinces')))],
            'city' => 'required|string|min:2|max:80',
            'address' => 'required|string|min:8|max:500',
            'postal_code' => 'nullable|string|max:10',
            'is_default' => 'nullable|boolean',
        ];
    }

    public function storeAddress(Request $request)
    {
        $data = $request->validate($this->addressRules(), ['phone.regex' => 'Enter a valid Pakistani mobile number, e.g. 0300 1234567.']);
        $user = auth()->user();
        $data['phone'] = CheckoutController::normalizePhone($data['phone']);
        $data['is_default'] = $request->boolean('is_default') || ! $user->addresses()->exists();
        if ($data['is_default']) $user->addresses()->update(['is_default' => false]);
        $user->addresses()->create($data);

        return back()->with('status', 'Address saved.');
    }

    public function updateAddress(Request $request, Address $address)
    {
        abort_unless($address->user_id === auth()->id(), 404);
        $data = $request->validate($this->addressRules(), ['phone.regex' => 'Enter a valid Pakistani mobile number, e.g. 0300 1234567.']);
        $data['phone'] = CheckoutController::normalizePhone($data['phone']);
        $data['is_default'] = $request->boolean('is_default') || $address->is_default;
        if ($data['is_default']) auth()->user()->addresses()->where('id', '!=', $address->id)->update(['is_default' => false]);
        $address->update($data);

        return back()->with('status', 'Address updated.');
    }

    public function destroyAddress(Address $address)
    {
        abort_unless($address->user_id === auth()->id(), 404);
        $address->delete();

        return back()->with('status', 'Address removed.');
    }

    public function returns()
    {
        $returns = ReturnRequest::where('user_id', auth()->id())->with('order', 'items.orderItem')->latest()->paginate(10);

        return view('account.returns', ['requests' => $returns]);
    }

    public function returnCreate(Order $order)
    {
        abort_unless($order->user_id === auth()->id(), 404);
        abort_unless(Setting::get('returns_enabled', 1) && $order->returnWindowOpen(), 403, 'This order is outside the return window.');
        $order->load('items.variant.product.variants.optionValues.type');

        return view('account.return-create', compact('order'));
    }

    public function returnStore(Request $request, Order $order)
    {
        abort_unless($order->user_id === auth()->id(), 404);
        abort_unless(Setting::get('returns_enabled', 1) && $order->returnWindowOpen(), 403, 'This order is outside the return window.');
        $data = $request->validate([
            'type' => ['required', Rule::in(['return', 'exchange'])],
            'reason' => 'required|string|max:120',
            'details' => 'nullable|string|max:2000',
            'items' => 'required|array|min:1',
            'items.*.order_item_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1|max:10',
            'items.*.exchange_variant_id' => 'nullable|integer|exists:product_variants,id',
            'photos' => 'nullable|array|max:4',
            'photos.*' => 'image|mimes:jpg,jpeg,png,webp|max:4096',
        ]);
        $rr = DB::transaction(function () use ($data, $order, $request) {
            $rr = ReturnRequest::create([
                'number' => 'RR'.now()->format('ymd').strtoupper(Str::random(4)),
                'order_id' => $order->id, 'user_id' => auth()->id(),
                'type' => $data['type'], 'reason' => $data['reason'], 'details' => $data['details'] ?? null,
                'photos' => collect($request->file('photos', []))->map(fn ($f) => $f->store('return-photos', 'local'))->all(),
            ]);
            foreach ($data['items'] as $row) {
                $oi = OrderItem::where('order_id', $order->id)->whereKey($row['order_item_id'])->firstOrFail();
                $busy = \App\Models\ReturnRequestItem::where('order_item_id', $oi->id)->whereHas('returnRequest', fn ($r) => $r->whereIn('status', ['requested', 'approved', 'received', 'completed']))->exists();
                if ($busy) throw \Illuminate\Validation\ValidationException::withMessages(['return' => $oi->name.' already has a return or exchange request.']);
                if ($data['type'] === 'exchange' && ! empty($row['exchange_variant_id'])) {
                    $ok = ProductVariant::whereKey($row['exchange_variant_id'])->where('product_id', $oi->product_id)->where('is_active', true)->where('stock', '>', 0)->exists();
                    if (! $ok) throw \Illuminate\Validation\ValidationException::withMessages(['return' => 'The replacement size you chose is not available. Please pick another.']);
                }
                $rr->items()->create([
                    'order_item_id' => $oi->id,
                    'quantity' => min((int) $row['quantity'], $oi->quantity),
                    'exchange_variant_id' => $data['type'] === 'exchange' ? ($row['exchange_variant_id'] ?? null) : null,
                ]);
            }

            return $rr;
        });
        Admin::log('return_requested', $rr, $rr->number.' for '.$order->number);

        return redirect()->route('account.returns')->with('status', 'Request '.$rr->number.' submitted. We will contact you shortly.');
    }

    // ----- reviews -----
    public function reviewStore(Request $request, Product $product)
    {
        $data = $request->validate(['rating' => 'required|integer|min:1|max:5', 'title' => 'nullable|string|max:120', 'body' => 'required|string|min:10|max:1500']);
        $user = auth()->user();
        $item = OrderItem::where('product_id', $product->id)
            ->whereHas('order', fn ($o) => $o->where('user_id', $user->id)->where('status', 'delivered'))->first();
        abort_unless($item, 403, 'Reviews can be left by customers who have received this product.');

        Review::updateOrCreate(
            ['product_id' => $product->id, 'user_id' => $user->id],
            $data + ['order_item_id' => $item->id, 'author_name' => explode(' ', $user->name)[0], 'is_verified_purchase' => true, 'status' => 'pending'],
        );
        Admin::log('review_submitted', $product, $product->sku, $user->id);

        return back()->with('status', 'Thank you. Your review will appear once approved.');
    }
}
