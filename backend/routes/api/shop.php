<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Admin\SettingController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\PasswordController;
use App\Http\Controllers\Api\V1\Auth\ProfileController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Shop\AddressController;
use App\Http\Controllers\Api\V1\Shop\BannerController;
use App\Http\Controllers\Api\V1\Shop\CartController;
use App\Http\Controllers\Api\V1\Shop\CategoryController;
use App\Http\Controllers\Api\V1\Shop\CheckoutController;
use App\Http\Controllers\Api\V1\Shop\ContactController;
use App\Http\Controllers\Api\V1\Shop\CustomerPaymentMethodController;
use App\Http\Controllers\Api\V1\Shop\FaqController;
use App\Http\Controllers\Api\V1\Shop\ProductController;
use App\Http\Controllers\Api\V1\Shop\QuestionController;
use App\Http\Controllers\Api\V1\Shop\ReviewController;
use App\Http\Controllers\Api\V1\Shop\RewardController;
use App\Http\Controllers\Api\V1\Shop\RewardInfoController;
use App\Http\Controllers\Api\V1\Shop\ShippingController;
use App\Http\Controllers\Api\V1\Shop\TradeController;
use App\Models\PaymentMethod;
use Illuminate\Support\Facades\Route;

/*
| Storefront API -- public browsing plus the signed-in customer's own account.
*/

Route::get('settings', [SettingController::class, 'publicSettings'])
    ->name('settings');

// What the shop accepts, for the footer. Public and cart-free, unlike the
// list inside the checkout payload.
Route::get('accepted-payments', function () {
    return response()->json([
        'data' => PaymentMethod::query()
            ->active()
            ->orderBy('position')
            ->get(['id', 'name', 'code', 'logo'])
            ->map(fn ($method) => [
                'id' => $method->id,
                'name' => $method->name,
                'code' => $method->code,
                'logo' => $method->logo,
            ]),
    ]);
})->name('accepted-payments');

Route::get('rewards', [RewardInfoController::class, 'show'])
    ->name('rewards');

// Balance only, by phone, with no login -- so it is rate limited the same
// as contact: open to anyone, and a plausible target for enumeration.
Route::post('rewards/balance', [RewardInfoController::class, 'balanceByPhone'])
    ->middleware('throttle:rewards-balance')
    ->name('rewards.balance');

// What the category sidebar can offer: brands with something behind them,
// and the price range actually on sale.
Route::get('product-filters', [ProductController::class, 'filters'])
    ->name('product-filters');

Route::get('faqs', [FaqController::class, 'index'])
    ->name('faqs');

// Open to anyone, hence its own tight limiter.
Route::post('contact', [ContactController::class, 'store'])
    ->middleware('throttle:contact')
    ->name('contact.store');

Route::get('banners', [BannerController::class, 'index'])
    ->name('banners.index');

/*
| Public product catalog.
*/

// Categories for the storefront navigation, and the per-category product
// strips the home page shows -- one request for the whole home page, rather
// than one per strip.
Route::get('categories', [CategoryController::class, 'index'])
    ->name('categories.index');

Route::get('categories/featured', [CategoryController::class, 'featured'])
    ->name('categories.featured');

Route::get('products', [ProductController::class, 'index'])
    ->name('products.index');

// Before the {slug} route below, or "trending" is read as a product slug.
Route::get('products/trending', [ProductController::class, 'trending'])
    ->name('products.trending');

Route::get('products/{product:slug}/goes-with', [ProductController::class, 'goesWith'])
    ->name('products.goes-with');

Route::get('products/{product:slug}', [ProductController::class, 'show'])
    ->name('products.show');

// Approved reviews for a product, public.
Route::get('products/{product:slug}/reviews', [ReviewController::class, 'index'])
    ->name('products.reviews.index');

// Product Q&A. Both public, and asking deliberately needs no account -- the
// question comes before the purchase, so it comes before the login too. Its
// own limiter, for the same reason the contact form has one.
Route::get('products/{product:slug}/questions', [QuestionController::class, 'index'])
    ->name('products.questions.index');

Route::post('products/{product:slug}/questions', [QuestionController::class, 'store'])
    ->middleware('throttle:questions')
    ->name('products.questions.store');

/*
| Guest-only auth.
*/

Route::middleware('throttle:auth')->group(function (): void {
    Route::post('auth/register', RegisterController::class)
        ->name('auth.register');

    Route::post('auth/login', [LoginController::class, 'store'])
        ->name('auth.login');

    Route::post('auth/forgot-password', [PasswordController::class, 'forgot'])
        ->name('auth.forgot');

    Route::post('auth/reset-password', [PasswordController::class, 'reset'])
        ->name('auth.reset');
});

/*
| The basket.
|
| Guests included: a shopper must be able to fill a cart before deciding
| whether to make an account. The cart is identified by a token the server
| sets as a cookie, so signing in later keeps the basket rather than
| replacing it with an empty one.
*/

Route::get('cart', [CartController::class, 'show'])->name('cart.show');
Route::post('cart/items', [CartController::class, 'store'])->name('cart.items.store');
Route::put('cart/items/{item}', [CartController::class, 'update'])->name('cart.items.update');
Route::delete('cart/items/{item}', [CartController::class, 'destroy'])->name('cart.items.destroy');
Route::delete('cart', [CartController::class, 'clear'])->name('cart.clear');

// Which lines the next checkout will actually buy. Never removes a line --
// see CartService::setSelected -- so this is safe to call as often as a
// checkbox is clicked.
Route::put('cart/items/{item}/selection', [CartController::class, 'selectItem'])->name('cart.items.select');
Route::put('cart/selection', [CartController::class, 'selectAll'])->name('cart.select-all');

Route::post('cart/coupon', [CartController::class, 'applyCoupon'])->name('cart.coupon.apply');
Route::delete('cart/coupon', [CartController::class, 'removeCoupon'])->name('cart.coupon.remove');

// Spending loyalty points on this basket. Requires a signed-in customer --
// enforced in the controller, since a guest has no balance to spend.
Route::post('cart/reward-points', [CartController::class, 'redeemPoints'])->name('cart.reward-points.apply');
Route::delete('cart/reward-points', [CartController::class, 'removeRewardPoints'])->name('cart.reward-points.remove');

/*
| Delivery charges. Public, because "what does delivery cost to my area?" is
| a question people ask before they are willing to register.
*/

// The districts every address form offers. One list, so the dropdown and the
// validation behind it cannot disagree.
Route::get('districts', [ShippingController::class, 'districts'])->name('districts');

Route::get('shipping/zones', [ShippingController::class, 'zones'])->name('shipping.zones');
Route::post('shipping/quote', [ShippingController::class, 'quote'])->name('shipping.quote');

/*
| Checkout.
|
| Guests can order: requiring an account before someone can buy loses sales,
| and the address they type is all the shop actually needs. What the request
| may contain is an address, a delivery option, a payment method and a note --
| never a price or a total.
*/

Route::get('checkout', [CheckoutController::class, 'show'])->name('checkout.show');
Route::post('checkout/shipping-options', [CheckoutController::class, 'shippingOptions'])
    ->name('checkout.shipping-options');
Route::post('checkout', [CheckoutController::class, 'store'])->name('checkout.store');

/*
| A single order, for whoever placed it.
|
| Outside the auth group on purpose: guests can buy here, so guests must be
| able to see what they bought. Without a session they have to produce the
| delivery phone number as well as the order number -- the number alone is
| sequential and would hand out addresses to anyone counting upwards.
*/

Route::get('orders/{number}', [CheckoutController::class, 'showOrder'])->name('orders.show');
Route::post('orders/{number}/cancel', [CheckoutController::class, 'cancel'])->name('orders.cancel');
Route::post('orders/{number}/returns', [CheckoutController::class, 'requestReturn'])
    ->middleware('throttle:10,1')
    ->name('orders.returns.store');

// "I have sent the money, here is the bKash id." A note for staff to check
// against the statement -- it marks nothing paid on its own.
Route::post('orders/{number}/payment-reference', [CheckoutController::class, 'submitPaymentReference'])
    ->name('orders.payment-reference');

// Wholesale / reseller applications. Public like contact, throttled alike;
// approval is what turns the account into a trade account.
Route::get('trade/reseller/registration-status', [TradeController::class, 'registrationStatus'])
    ->name('trade.reseller.registration-status');
Route::post('trade/{type}/apply', [TradeController::class, 'apply'])
    ->whereIn('type', ['wholesale', 'reseller'])
    ->middleware('throttle:contact')
    ->name('trade.apply');

Route::middleware(['auth:sanctum', 'account.active'])->group(function (): void {
    Route::post('auth/logout', [LoginController::class, 'destroy'])
        ->name('auth.logout');

    // The customer's own address book.
    Route::get('addresses', [AddressController::class, 'index'])->name('addresses.index');
    Route::post('addresses', [AddressController::class, 'store'])->name('addresses.store');
    Route::put('addresses/{address}', [AddressController::class, 'update'])->name('addresses.update');
    Route::delete('addresses/{address}', [AddressController::class, 'destroy'])->name('addresses.destroy');

    // The customer's own saved payment details -- their bKash number, not
    // the shop's list of what it accepts.
    Route::get('payment-methods', [CustomerPaymentMethodController::class, 'index'])->name('payment-methods.index');
    Route::post('payment-methods', [CustomerPaymentMethodController::class, 'store'])->name('payment-methods.store');
    Route::put('payment-methods/{paymentMethod}', [CustomerPaymentMethodController::class, 'update'])->name('payment-methods.update');
    Route::delete('payment-methods/{paymentMethod}', [CustomerPaymentMethodController::class, 'destroy'])->name('payment-methods.destroy');

    // The customer's own order history.
    Route::get('orders', [CheckoutController::class, 'index'])->name('orders.index');

    // The customer's own reward point history.
    Route::get('rewards/history', [RewardController::class, 'history'])->name('rewards.history');

    Route::get('auth/me', [ProfileController::class, 'show'])
        ->name('auth.me');

    Route::put('auth/profile', [ProfileController::class, 'update'])
        ->name('auth.profile.update');

    Route::put('auth/password', [PasswordController::class, 'update'])
        ->name('auth.password.update');

    // Wholesale / reseller account area. Channel prices inside are gated
    // on the approved role in the controller.
    Route::get('trade/me', [TradeController::class, 'me'])->name('trade.me');
    Route::get('trade/{type}/catalog', [TradeController::class, 'catalog'])
        ->whereIn('type', ['wholesale', 'reseller'])->name('trade.catalog');
    Route::get('trade/{type}/profile', [TradeController::class, 'profile'])
        ->whereIn('type', ['wholesale', 'reseller'])->name('trade.profile');
    Route::put('trade/{type}/profile', [TradeController::class, 'updateProfile'])
        ->whereIn('type', ['wholesale', 'reseller'])->name('trade.profile.update');
    Route::post('trade/orders', [TradeController::class, 'storeOrder'])->name('trade.orders.store');
    Route::get('trade/orders', [TradeController::class, 'myOrders'])->name('trade.orders.index');
    Route::get('trade/orders/{order}', [TradeController::class, 'showOrder'])->name('trade.orders.show');
    Route::post('trade/orders/{order}/cancel', [TradeController::class, 'cancelOrder'])->name('trade.orders.cancel');
    Route::get('trade/orders/{order}/reorder', [TradeController::class, 'reorder'])->name('trade.orders.reorder');
    Route::get('trade/earnings', [TradeController::class, 'earnings'])->name('trade.earnings');
    Route::get('trade/withdrawals', [TradeController::class, 'withdrawals'])->name('trade.withdrawals.index');
    Route::post('trade/withdrawals', [TradeController::class, 'storeWithdrawal'])->name('trade.withdrawals.store');
    Route::get('trade/dashboard', [TradeController::class, 'dashboard'])->name('trade.dashboard');
    Route::get('trade/report', [TradeController::class, 'report'])->name('trade.report');
    // Reseller customer book (approved resellers; ownership-checked).
    Route::get('trade/customers', [TradeController::class, 'customers'])->name('trade.customers.index');
    Route::post('trade/customers', [TradeController::class, 'storeCustomer'])->name('trade.customers.store');
    Route::get('trade/customers/{customer}', [TradeController::class, 'showCustomer'])->name('trade.customers.show');
    Route::put('trade/customers/{customer}', [TradeController::class, 'updateCustomer'])->name('trade.customers.update');
    Route::delete('trade/customers/{customer}', [TradeController::class, 'destroyCustomer'])->name('trade.customers.destroy');
    Route::get('trade/customers/{customer}/orders', [TradeController::class, 'customerOrders'])->name('trade.customers.orders');
    // In-app trade notifications.
    Route::get('trade/notifications', [TradeController::class, 'notifications'])->name('trade.notifications.index');
    Route::post('trade/notifications/read-all', [TradeController::class, 'readAllNotifications'])->name('trade.notifications.read-all');
    Route::post('trade/notifications/{notification}/read', [TradeController::class, 'readNotification'])->name('trade.notifications.read');

    // The customer's own review of a product they bought.
    Route::get('products/{product:slug}/reviews/mine', [ReviewController::class, 'mine'])
        ->name('products.reviews.mine');
    Route::post('products/{product:slug}/reviews', [ReviewController::class, 'store'])
        ->name('products.reviews.store');
    Route::put('products/{product:slug}/reviews/{review}', [ReviewController::class, 'update'])
        ->name('products.reviews.update');
    Route::delete('products/{product:slug}/reviews/{review}', [ReviewController::class, 'destroy'])
        ->name('products.reviews.destroy');
});
