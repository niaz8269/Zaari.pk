<?php

namespace App\Services;

use App\Models\Setting;
use App\Support\Media;
use Illuminate\Support\Facades\DB;
use App\Models\Cart;
use App\Models\Coupon;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

class CartService
{
    const COOKIE = 'zaari_cart';

    protected ?Cart $cart = null;

    public function __construct(protected ShippingService $shipping) {}

    public function token(): ?string
    {
        $t = request()->cookie(self::COOKIE);

        return is_string($t) && preg_match('/^[A-Za-z0-9]{40}$/', $t) ? $t : null;
    }

    /** Get the current cart; optionally create it (and queue its cookie). */
    public function current(bool $create = false): ?Cart
    {
        if ($this->cart) return $this->cart;

        $token = $this->token();
        $cart = $token ? Cart::where('token', $token)->first() : null;

        if (! $cart && auth()->check()) {
            $cart = Cart::where('user_id', auth()->id())->latest('last_activity_at')->first();
        }

        if (! $cart && $create) {
            $cart = Cart::create(['token' => Str::random(40), 'user_id' => auth()->id(), 'last_activity_at' => now()]);
        }

        if ($cart && $cart->token !== $token) {
            Cookie::queue(cookie(self::COOKIE, $cart->token, 60 * 24 * 60, '/', null, request()->isSecure(), true, false, 'lax'));
        }

        return $this->cart = $cart;
    }

    /** Merge the guest cart into the user's cart on login. */
    public function mergeOnLogin(int $userId): void
    {
        $token = $this->token();
        $guest = $token ? Cart::where('token', $token)->whereNull('user_id')->with('items')->first() : null;
        $userCart = Cart::where('user_id', $userId)->latest('last_activity_at')->first();

        if (! $guest) return;

        DB::transaction(function () use ($guest, $userCart, $userId) {
            if (! $userCart) {
                $guest->update(['user_id' => $userId]);

                return;
            }
            foreach ($guest->items as $it) {
                $existing = $userCart->items()->where('product_variant_id', $it->product_variant_id)->first();
                $existing ? $existing->increment('quantity', $it->quantity) : $userCart->items()->create(['product_variant_id' => $it->product_variant_id, 'quantity' => $it->quantity]);
            }
            if (! $userCart->coupon_code && $guest->coupon_code) $userCart->coupon_code = $guest->coupon_code;
            $userCart->last_activity_at = now();
            $userCart->save();
            $guest->delete();
            Cookie::queue(cookie(self::COOKIE, $userCart->token, 60 * 24 * 60, '/', null, request()->isSecure(), true, false, 'lax'));
        });
        $this->cart = null;
    }

    public function count(): int
    {
        $cart = $this->current();

        return $cart ? (int) $cart->items()->sum('quantity') : 0;
    }

    public function add(int $variantId, int $qty = 1, ?string $source = null): array
    {
        $variant = ProductVariant::with('product')->whereKey($variantId)->first();
        if (! $variant || ! $variant->is_active || $variant->product->status !== 'active') {
            throw new \DomainException('This item is no longer available.');
        }
        $cart = $this->current(true);
        $item = $cart->items()->where('product_variant_id', $variantId)->first();
        $newQty = ($item?->quantity ?? 0) + max(1, $qty);
        if ($variant->stock < 1) throw new \DomainException('Sorry, this size is out of stock.');
        if ($newQty > $variant->stock) throw new \DomainException("Only {$variant->stock} available in this size.");
        $source = in_array($source, ['showroom'], true) ? $source : null;
        $item ? $item->update(['quantity' => $newQty] + ($source && ! $item->source ? ['source' => $source] : [])) : $cart->items()->create(['product_variant_id' => $variantId, 'quantity' => $newQty, 'source' => $source]);
        $this->touch($cart);

        return $this->summary();
    }

    public function update(int $itemId, int $qty): array
    {
        $cart = $this->current();
        $item = $cart?->items()->with('variant')->whereKey($itemId)->first();
        if (! $item) return $this->summary();
        if ($qty <= 0) {
            $item->delete();
        } else {
            if ($qty > $item->variant->stock) throw new \DomainException("Only {$item->variant->stock} available in this size.");
            $item->update(['quantity' => $qty]);
        }
        $this->touch($cart);

        return $this->summary();
    }

    public function remove(int $itemId): array
    {
        return $this->update($itemId, 0);
    }

    /** Empty the current cart after a successful order. */
    public function clear(): void
    {
        $cart = $this->current();
        if (! $cart) return;
        $cart->items()->delete();
        $cart->update(['coupon_code' => null, 'last_activity_at' => now()]);
        $this->cart = $cart->fresh();
    }

    public function applyCoupon(?string $code): array
    {
        $cart = $this->current(true);
        $code = strtoupper(trim((string) $code));
        if ($code === '') {
            $cart->update(['coupon_code' => null]);

            return $this->summary();
        }
        $coupon = Coupon::where('code', $code)->first();
        if (! $coupon) throw new \DomainException('That coupon code is not valid.');
        $sub = $this->summary()['subtotal'];
        [, , $err] = $coupon->evaluate($sub, auth()->id(), request('phone'));
        if ($err) throw new \DomainException($err);
        $cart->update(['coupon_code' => $coupon->code]);

        return $this->summary();
    }

    protected function touch(Cart $cart): void
    {
        $cart->update(['last_activity_at' => now(), 'recovery_sent_at' => null]);
        $this->cart = $cart->fresh();
    }

    /** Full cart summary. $province/$city optional for shipping quote. */
    public function summary(?string $province = null, ?string $city = null, ?string $paymentMethod = null): array
    {
        $cart = $this->current();
        $lines = [];
        $subtotal = 0;
        $original = 0;
        if ($cart) {
            $cart->loadMissing(['items.variant.product.images', 'items.variant.optionValues.type']);
            foreach ($cart->items as $item) {
                $v = $item->variant;
                if (! $v || ! $v->product) continue;
                $unit = $v->current_price;
                $orig = $v->base_price;
                $qty = $item->quantity;
                $problem = null;
                if (! $v->is_active || $v->product->status !== 'active') $problem = 'unavailable';
                elseif ($v->stock < 1) $problem = 'out_of_stock';
                elseif ($qty > $v->stock) $problem = 'limited';
                $lines[] = [
                    'id' => $item->id,
                    'variant_id' => $v->id,
                    'product_id' => $v->product_id,
                    'name' => $v->product->name,
                    'slug' => $v->product->slug,
                    'url' => route('product.show', $v->product->slug),
                    'sku' => $v->sku,
                    'size' => $v->size,
                    'color' => $v->color,
                    'options' => $v->optionValues->mapWithKeys(fn ($o) => [$o->type->name => $o->value])->all(),
                    'image' => $this->imageFor($v),
                    'unit' => $unit,
                    'original' => $orig,
                    'qty' => $qty,
                    'total' => $unit * $qty,
                    'stock' => $v->stock,
                    'problem' => $problem,
                    'source' => $item->source,
                ];
                $subtotal += $unit * $qty;
                $original += $orig * $qty;
            }
        }

        $discount = 0;
        $freeShipCoupon = false;
        $couponError = null;
        $coupon = null;
        $code = $cart?->coupon_code;
        if ($code) {
            $coupon = Coupon::where('code', $code)->first();
            if ($coupon) {
                [$discount, $freeShipCoupon, $couponError] = $coupon->evaluate($subtotal, auth()->id(), $paymentMethod === null ? null : null);
                if ($couponError) {
                    $discount = 0;
                    $freeShipCoupon = false;
                }
            } else {
                $couponError = 'That coupon code is not valid.';
            }
        }

        $afterDiscount = max(0, $subtotal - $discount);
        $quote = $this->shipping->quote($province, $city, $afterDiscount);
        $shipping = ($freeShipCoupon || ! $lines) ? 0 : $quote['rate'];
        $codFee = ($paymentMethod === 'cod' && $lines) ? (int) Setting::get('cod_fee', 0) : 0;
        if ($freeShipCoupon) $quote['free'] = true;

        return [
            'lines' => $lines,
            'count' => array_sum(array_column($lines, 'qty')),
            'subtotal' => $subtotal,
            'original' => $original,
            'savings' => max(0, $original - $subtotal),
            'discount' => $discount,
            'coupon' => $coupon?->code,
            'coupon_error' => $couponError,
            'shipping' => $shipping,
            'shipping_quote' => $quote,
            'cod_fee' => $codFee,
            'total' => $afterDiscount + $shipping + $codFee,
            'has_problems' => collect($lines)->contains(fn ($l) => $l['problem']),
        ];
    }

    protected function imageFor(ProductVariant $v): string
    {
        $color = $v->option('color');
        $img = $color ? $v->product->images->firstWhere('color_value_id', $color->id) : null;
        $img ??= $v->product->images->first();

        return Media::url($img?->path);
    }
}
