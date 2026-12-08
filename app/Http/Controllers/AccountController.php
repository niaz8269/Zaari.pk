<?php

namespace App\Http\Controllers;

use App\Http\Requests\AddressRequest;
use App\Http\Requests\StoreReturnRequest;
use App\Http\Requests\StoreReviewRequest;
use App\Http\Requests\UpdatePasswordRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Models\Address;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ReturnRequest;
use App\Models\Review;
use App\Services\OrderService;
use App\Services\ReturnService;
use App\Support\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AccountController extends Controller
{
    public function __construct(protected OrderService $orders, protected ReturnService $returns) {}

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
        $this->authorize('view', $order);
        $order->load('items', 'histories', 'payments', 'returnRequests');
        $paymentMethods = config('zaari.payment_methods');
        $steps = ['pending', 'confirmed', 'processing', 'shipped', 'delivered'];

        return view('account.order', compact('order', 'paymentMethods', 'steps'));
    }

    public function cancel(Request $request, Order $order)
    {
        $this->authorize('cancel', $order);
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

    public function profile()
    {
        return view('account.profile', ['user' => auth()->user()]);
    }

    public function updateProfile(UpdateProfileRequest $request)
    {
        $data = $request->validated();
        $user = auth()->user();
        $user->forceFill([
            'name' => $data['name'],
            'phone' => ! empty($data['phone']) ? CheckoutController::normalizePhone($data['phone']) : null,
            'marketing_consent' => $request->boolean('marketing_consent'),
        ])->save();
        Admin::log('profile_updated', $user, $user->email);
        try { app(\App\Services\LeadConversionService::class)->forUser($user->fresh()); } catch (\Throwable $e) { report($e); }

        return back()->with('status', 'Profile updated.');
    }

    public function updatePassword(UpdatePasswordRequest $request)
    {
        auth()->user()->forceFill(['password' => Hash::make($request->validated('password')), 'remember_token' => Str::random(60)])->save();
        Admin::log('password_changed', auth()->user(), auth()->user()->email);

        return back()->with('status', 'Password changed.');
    }

    public function addresses()
    {
        return view('account.addresses', ['addresses' => auth()->user()->addresses()->orderByDesc('is_default')->latest()->get(), 'provinces' => config('zaari.provinces')]);
    }

    public function storeAddress(AddressRequest $request)
    {
        $data = $request->validated();
        $user = auth()->user();
        $data['phone'] = CheckoutController::normalizePhone($data['phone']);
        $data['is_default'] = $request->boolean('is_default') || ! $user->addresses()->exists();
        if ($data['is_default']) $user->addresses()->update(['is_default' => false]);
        $user->addresses()->create($data);

        return back()->with('status', 'Address saved.');
    }

    public function updateAddress(AddressRequest $request, Address $address)
    {
        $this->authorize('update', $address);
        $data = $request->validated();
        $data['phone'] = CheckoutController::normalizePhone($data['phone']);
        $data['is_default'] = $request->boolean('is_default') || $address->is_default;
        if ($data['is_default']) auth()->user()->addresses()->where('id', '!=', $address->id)->update(['is_default' => false]);
        $address->update($data);

        return back()->with('status', 'Address updated.');
    }

    public function destroyAddress(Address $address)
    {
        $this->authorize('delete', $address);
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
        $this->authorize('requestReturn', $order);
        $order->load('items.variant.product.variants.optionValues.type');

        return view('account.return-create', compact('order'));
    }

    public function returnStore(StoreReturnRequest $request, Order $order)
    {
        $rr = $this->returns->create($order, auth()->id(), $request->validated(), $request->file('photos', []));
        Admin::log('return_requested', $rr, $rr->number.' for '.$order->number);

        return redirect()->route('account.returns')->with('status', 'Request '.$rr->number.' submitted. We will contact you shortly.');
    }

    public function reviewStore(StoreReviewRequest $request, Product $product)
    {
        $user = auth()->user();
        $item = OrderItem::where('product_id', $product->id)
            ->whereHas('order', fn ($o) => $o->where('user_id', $user->id)->where('status', 'delivered'))->first();
        abort_unless($item, 403, 'Reviews can be left by customers who have received this product.');

        Review::updateOrCreate(
            ['product_id' => $product->id, 'user_id' => $user->id],
            $request->validated() + ['order_item_id' => $item->id, 'author_name' => explode(' ', $user->name)[0], 'is_verified_purchase' => true, 'status' => 'pending'],
        );
        Admin::log('review_submitted', $product, $product->sku, $user->id);

        return back()->with('status', 'Thank you. Your review will appear once approved.');
    }
}
