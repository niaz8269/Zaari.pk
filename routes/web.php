<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\ShopController;
use Illuminate\Support\Facades\Route;

// ---------- Storefront ----------
Route::get('/', [ShopController::class, 'home'])->name('home');
Route::get('/shop', [ShopController::class, 'shop'])->name('shop');
Route::get('/category/{category}', [ShopController::class, 'category'])->name('category.show');
Route::get('/brand/{slug}', [ShopController::class, 'brand'])->name('brand.show');
Route::get('/collections', [ShopController::class, 'collections'])->name('collections.index');
Route::get('/collections/{collection}', [ShopController::class, 'collection'])->name('collections.show');
Route::get('/product/{product}', [ShopController::class, 'product'])->name('product.show');
Route::get('/product/{product}/quick', [ShopController::class, 'quick'])->name('product.quick');
Route::get('/search', [ShopController::class, 'search'])->name('search');
Route::get('/search/suggest', [ShopController::class, 'suggest'])->name('search.suggest')->middleware('throttle:120,1,search.suggest');

// ---------- Cart ----------
Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
Route::get('/cart/drawer', [CartController::class, 'drawer'])->name('cart.drawer');
Route::post('/cart/add', [CartController::class, 'add'])->name('cart.add')->middleware('throttle:60,1,cart.add');
Route::post('/cart/update', [CartController::class, 'update'])->name('cart.update')->middleware('throttle:120,1,cart.update');
Route::post('/cart/remove', [CartController::class, 'remove'])->name('cart.remove')->middleware('throttle:120,1,cart.remove');
Route::post('/cart/coupon', [CartController::class, 'coupon'])->name('cart.coupon')->middleware('throttle:20,1,cart.coupon');
Route::post('/back-in-stock', [CartController::class, 'backInStock'])->name('back-in-stock')->middleware('throttle:10,1,back-in-stock');
Route::post('/leads', [\App\Http\Controllers\LeadController::class, 'store'])->name('leads.store')->middleware('throttle:12,1,leads.store');
Route::get('/webhooks/whatsapp', [\App\Http\Controllers\WhatsAppWebhookController::class, 'verify'])->middleware('throttle:60,1,wa.webhook');
Route::post('/webhooks/whatsapp', [\App\Http\Controllers\WhatsAppWebhookController::class, 'receive'])->middleware('throttle:300,1,wa.webhook');
Route::get('/whatsapp-optout/{token}', [\App\Http\Controllers\LeadController::class, 'optOut'])->name('leads.optout');

// ---------- Wishlist ----------
Route::get('/wishlist', [CartController::class, 'wishlist'])->name('wishlist');
Route::post('/wishlist/toggle', [CartController::class, 'wishlistToggle'])->name('wishlist.toggle')->middleware('throttle:60,1,wishlist.toggle');

// ---------- Checkout & orders ----------
Route::get('/checkout', [CheckoutController::class, 'show'])->name('checkout');
Route::get('/checkout/quote', [CheckoutController::class, 'quote'])->name('checkout.quote');
Route::post('/checkout', [CheckoutController::class, 'place'])->name('checkout.place')->middleware('throttle:10,1,checkout.place');
Route::get('/order/{token}/thanks', [CheckoutController::class, 'thanks'])->name('order.thanks');
Route::post('/order/{token}/proof', [CheckoutController::class, 'proof'])->name('order.proof')->middleware('throttle:10,1,order.proof');
Route::get('/track-order', [CheckoutController::class, 'lookup'])->name('order.lookup');
Route::post('/track-order', [CheckoutController::class, 'lookup'])->middleware('throttle:15,1,track-order');
Route::get('/track/{token}', [CheckoutController::class, 'track'])->name('order.track');

// ---------- Auth ----------
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1,register');
    Route::get('/forgot-password', [AuthController::class, 'showForgot'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendReset'])->name('password.email')->middleware('throttle:5,1,password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'reset'])->name('password.update')->middleware('throttle:6,1,password.update');
});
Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// ---------- Account ----------
Route::middleware('auth')->prefix('account')->name('account.')->group(function () {
    Route::get('/', [AccountController::class, 'dashboard'])->name('dashboard');
    Route::get('/orders', [AccountController::class, 'orders'])->name('orders');
    Route::get('/orders/{order:number}', [AccountController::class, 'order'])->name('order');
    Route::post('/orders/{order:number}/cancel', [AccountController::class, 'cancel'])->name('order.cancel');
    Route::get('/profile', [AccountController::class, 'profile'])->name('profile');
    Route::post('/profile', [AccountController::class, 'updateProfile'])->name('profile.update');
    Route::post('/password', [AccountController::class, 'updatePassword'])->name('password.update');
    Route::get('/addresses', [AccountController::class, 'addresses'])->name('addresses');
    Route::post('/addresses', [AccountController::class, 'storeAddress'])->name('addresses.store');
    Route::put('/addresses/{address}', [AccountController::class, 'updateAddress'])->name('addresses.update');
    Route::delete('/addresses/{address}', [AccountController::class, 'destroyAddress'])->name('addresses.destroy');
    Route::get('/returns', [AccountController::class, 'returns'])->name('returns');
    Route::get('/orders/{order:number}/return', [AccountController::class, 'returnCreate'])->name('returns.create');
    Route::post('/orders/{order:number}/return', [AccountController::class, 'returnStore'])->name('returns.store');
    Route::post('/reviews/{product}', [AccountController::class, 'reviewStore'])->name('reviews.store');
});

// ---------- Content ----------
Route::get('/page/{slug}', [PageController::class, 'show'])->name('page.show');
Route::get('/faqs', [PageController::class, 'faqs'])->name('faqs');
Route::get('/size-guide', [PageController::class, 'sizeGuide'])->name('size-guide');
Route::get('/journal', [PageController::class, 'journal'])->name('journal');
Route::post('/reviews/{review}/report', [\App\Http\Controllers\ReviewReportController::class, 'store'])->middleware('throttle:6,1,review.report')->whereNumber('review')->name('reviews.report');
Route::get('/journal/category/{slug}', [PageController::class, 'journalCategory'])->name('journal.category');
Route::get('/journal/{slug}', [PageController::class, 'post'])->name('journal.show');
Route::post('/newsletter', [PageController::class, 'subscribe'])->name('newsletter.subscribe')->middleware('throttle:forms');
Route::get('/marketing/unsubscribe/{user}', [PageController::class, 'marketingUnsubscribe'])->middleware('signed')->whereNumber('user')->name('marketing.unsubscribe');
Route::get('/unsubscribe/{token}', [PageController::class, 'unsubscribe'])->name('newsletter.unsubscribe');
Route::get('/virtual-store', [\App\Http\Controllers\VirtualStoreController::class, 'show'])->name('virtual-store');
Route::get('/virtual-store/data', [\App\Http\Controllers\VirtualStoreController::class, 'data'])->name('virtual-store.data')->middleware('throttle:60,1,vs.data');
Route::post('/virtual-store/events', [\App\Http\Controllers\VirtualStoreController::class, 'events'])->name('virtual-store.events')->middleware('throttle:60,1,vs.events');
Route::get('/virtual-store/availability', [\App\Http\Controllers\VirtualStoreController::class, 'availability'])->name('virtual-store.availability')->middleware('throttle:120,1,vs.avail');
Route::get('/sitemap.xml', [PageController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [PageController::class, 'robots']);
Route::get('/placeholder/{hex}.svg', [PageController::class, 'placeholder'])->where('hex', '[0-9a-fA-F]{6}');

// ---------- Admin ----------
require __DIR__.'/admin.php';
