<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\File;
use Illuminate\Http\Request;
use App\Models\AppSetting;
use App\Models\User;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\RestaurantController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\BranchController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\RefundPolicyController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\SupportController;
use App\Http\Controllers\Admin\SupportQuestionController;
use App\Http\Controllers\Admin\FaqController;
use App\Http\Controllers\Admin\SystemUpdateController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\DriverController;
use App\Http\Controllers\Admin\DriverCashCollectionController;
use App\Http\Controllers\Admin\DeliveryAreaController;
use App\Http\Controllers\Admin\GigController;
use App\Http\Controllers\Admin\FleetController;
use App\Http\Controllers\Admin\HomeLayoutController;
use App\Http\Controllers\Admin\HomeSectionController;
use App\Http\Controllers\Admin\HomePromoController;
use App\Http\Controllers\Admin\ProductCardDesignController;
use App\Http\Controllers\Admin\PayoutController;
use App\Http\Controllers\Admin\PayoutSettingsController;
use App\Http\Controllers\Admin\RestaurantApprovalController;
use App\Http\Controllers\Admin\VendorBankController;
use App\Http\Controllers\Admin\WalletController;
use App\Http\Controllers\Admin\GiftCardController;
use App\Http\Controllers\Admin\RefundController;
use App\Http\Controllers\Admin\BrandController;
use App\Http\Controllers\Admin\PromotionEngineController;
use App\Http\Controllers\Admin\PartnerApplicationController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\ParcelVehicleTypeController;
use App\Http\Controllers\Admin\CuisineController;
use App\Http\Controllers\Admin\GlobalMenuCategoryController;
use App\Http\Controllers\Admin\GroceryMenuApprovalController;
use App\Http\Controllers\Admin\MasterMenuItemController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\PosController;
use App\Http\Controllers\Admin\ReviewController;
use App\Http\Controllers\Admin\CampaignController;
use App\Http\Controllers\Admin\CommissionController;
use App\Http\Controllers\Admin\PushNotificationController;
use App\Http\Controllers\Admin\DeliveryChargeController;
use App\Http\Controllers\Admin\TaxController;
use App\Http\Controllers\Admin\OfflineReasonController;
use App\Http\Controllers\Admin\CancellationLimitController;
use App\Http\Controllers\Admin\CelebrationTypeController;
use App\Http\Controllers\Admin\DiningBookingController;
use App\Http\Controllers\Admin\WebVisitTrackController as AdminWebVisitTrackController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PartnerController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\GatewayConnectController;
use App\Http\Controllers\ServicePwaController;
use App\Http\Controllers\StorefrontController;
use App\Http\Controllers\Customer\AddressController;
use App\Http\Controllers\Customer\OrderController as CustomerOrderController;
use App\Http\Controllers\Webhook\CashfreeWebhookController;
use App\Http\Controllers\Webhook\PaystackWebhookController;
use App\Http\Controllers\Webhook\RazorpayWebhookController;
use App\Http\Controllers\Webhook\StripeWebhookController;
use App\Http\Controllers\Webhook\OrderPaymentWebhookController;
use App\Http\Controllers\WebVisitTrackController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\DirectChatController;
use App\Http\Controllers\Branch\BranchDashboardController;
use App\Http\Controllers\Branch\DriverCashCollectionController as BranchDriverCashCollectionController;
use App\Services\MediaStorage;
use App\Support\LoginDestination;

// Language routes
require base_path('routes/language.php');

// Public routes
// The customer storefront is now served by the separate Next.js app (web/), not here â€” the
// root route sends visitors straight to login instead of rendering this app's own Blade
// storefront. Keeps the `storefront.home` route name (still referenced by `route()` calls
// throughout the storefront views for their own internal "home" links) pointed at `/`, just
// with different behavior when hit directly. login's own handler already redirects an
// already-authenticated user to their proper dashboard, so this doesn't need to duplicate that.
Route::get('/', function (Request $request) {
    if (! File::exists(storage_path('app/installed.lock'))) {
        return redirect()->route('install.show');
    }

    return redirect()->route('login');
})->name('storefront.home');
Route::redirect('/home', '/')->name('home');
Route::redirect('/storefront', '/');
Route::get('/services', [StorefrontController::class, 'serviceSelector'])->name('storefront.services.index');
Route::get('/service/{service}', [StorefrontController::class, 'serviceRedirect'])
    ->where('service', '[A-Za-z0-9_-]+')
    ->name('storefront.services.show');
Route::get('/storefront.webmanifest', [StorefrontController::class, 'manifest'])->name('storefront.pwa.manifest');
Route::get('/browse', [StorefrontController::class, 'search'])->name('storefront.search');
Route::get('/categories/{category}', [StorefrontController::class, 'category'])->name('storefront.categories.show');
Route::get('/stores', [StorefrontController::class, 'stores'])->name('storefront.stores.index');
Route::get('/stores/{store}/reviews', [StorefrontController::class, 'storeReviews'])->name('storefront.stores.reviews');
Route::get('/stores/{store}', [StorefrontController::class, 'store'])->name('storefront.stores.show');
Route::get('/products/{product}', [StorefrontController::class, 'product'])->whereNumber('product')->name('storefront.products.show');
Route::get('/offers', [StorefrontController::class, 'offers'])->name('storefront.offers');
Route::post('/cart/items', [StorefrontController::class, 'addToCart'])->name('storefront.cart.items.store');
Route::get('/storefront-location/lookup', fn () => response()->json(['results' => []]))->name('storefront.location.lookup');

// Cart is a guest-accessible session cart â€” browsing, adding, and editing
// items never requires an account. Only checkout (placing the order) does.
Route::get('/cart', [StorefrontController::class, 'cart'])->name('storefront.cart');
Route::put('/cart/items/{cartItem}', [StorefrontController::class, 'updateCartItem'])->whereNumber('cartItem')->name('storefront.cart.items.update');
Route::delete('/cart/items/{cartItem}', [StorefrontController::class, 'removeCartItem'])->whereNumber('cartItem')->name('storefront.cart.items.destroy');
Route::delete('/cart', [StorefrontController::class, 'clearCart'])->name('storefront.cart.clear');

Route::middleware('auth')->group(function () {
    Route::get('/storefront-checkout', [StorefrontController::class, 'checkout'])->name('storefront.checkout');
    Route::post('/storefront-checkout/preview', [StorefrontController::class, 'checkoutPreview'])->name('storefront.checkout.preview');
    Route::post('/storefront-orders', [CheckoutController::class, 'process'])->name('storefront.orders.store');
});
Route::get('/terms', function () {
    $settings = AppSetting::all()->pluck('value', 'key')->toArray();
    return view('legal', ['type' => 'terms', 'settings' => $settings]);
})->name('legal.terms');
Route::get('/privacy', function () {
    $settings = AppSetting::all()->pluck('value', 'key')->toArray();
    return view('legal', ['type' => 'privacy', 'settings' => $settings]);
})->name('legal.privacy');
Route::view('/privacy-policy', 'privacy-policy')->name('privacy-policy');
Route::get('/legal', function () {
    $settings = AppSetting::all()->pluck('value', 'key')->toArray();
    return view('legal', ['type' => 'legal', 'settings' => $settings]);
})->name('legal.index');

Route::view('/about', 'about')->name('about');
Route::view('/careers', 'careers')->name('careers');

Route::middleware('auth')->prefix('direct-chat')->name('direct-chat.')->group(function () {
    Route::get('/conversations', [DirectChatController::class, 'index'])->name('conversations');
    Route::get('/users', [DirectChatController::class, 'searchUsers'])->name('users');
    Route::post('/conversations', [DirectChatController::class, 'start'])->name('start');
    Route::get('/conversations/{conversation}', [DirectChatController::class, 'show'])->name('show');
    Route::post('/conversations/{conversation}/messages', [DirectChatController::class, 'store'])->name('messages.store');
    Route::post('/conversations/{conversation}/read', [DirectChatController::class, 'markRead'])->name('read');
});
Route::view('/blog', 'blog')->name('blog');
Route::view('/help', 'help')->name('help');
Route::view('/contact', 'contact')->name('contact');
Route::get('/faqs', function () {
    return view('faqs', ['faqs' => \App\Models\Faq::active()->ordered()->get()]);
})->name('faqs');

Route::get('/media/branding/{file}', function (string $file) {
    return MediaStorage::response('branding/' . basename($file));
})->where('file', '[^/]+')->name('media.branding');

Route::post('/set-location', function(Request $request) {
    $location = trim((string) $request->input('location'));
    $latitude = $request->input('latitude', $request->input('lat'));
    $longitude = $request->input('longitude', $request->input('lng'));

    if ($location !== '') {
        session(['delivery_location' => $location]);
    }

    session([
        'delivery_lat' => $latitude,
        'delivery_lng' => $longitude,
        'delivery_coordinates' => [
            'latitude' => $latitude,
            'longitude' => $longitude,
        ],
    ]);

    return response()->json([
        'success' => true,
        'location' => session('delivery_location'),
        'latitude' => $latitude,
        'longitude' => $longitude,
    ]);
})->name('storefront.location.update');

Route::get('/pwa/firebase-config', function () {
    $settings = AppSetting::all()->pluck('value', 'key');
    $enabled = filter_var($settings->get('firebase_enabled', '0'), FILTER_VALIDATE_BOOLEAN);
    $projectId = trim((string) $settings->get('firebase_project_id', ''));
    $firebaseConfig = [
        'apiKey' => trim((string) $settings->get('firebase_api_key', '')),
        'authDomain' => trim((string) $settings->get('firebase_auth_domain', '')) ?: ($projectId !== '' ? $projectId . '.firebaseapp.com' : ''),
        'databaseURL' => trim((string) $settings->get('firebase_database_url', '')),
        'projectId' => $projectId,
        'storageBucket' => trim((string) $settings->get('firebase_storage_bucket', '')),
        'messagingSenderId' => trim((string) $settings->get('firebase_messaging_sender_id', '')),
        'appId' => trim((string) $settings->get('firebase_app_id', '')),
    ];

    $firebaseConfig = array_filter($firebaseConfig, fn ($value) => filled($value));
    $hasRequiredConfig = filled($firebaseConfig['apiKey'] ?? null)
        && filled($firebaseConfig['projectId'] ?? null)
        && filled($firebaseConfig['messagingSenderId'] ?? null)
        && filled($firebaseConfig['appId'] ?? null);

    return response()->json([
        'enabled' => $enabled && $hasRequiredConfig,
        'firebaseConfig' => $firebaseConfig,
        'vapidKey' => trim((string) $settings->get('firebase_web_push_certificate_key', '')),
    ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
})->name('storefront.pwa.firebase-config');

Route::post('/pwa/fcm-token', function (Request $request) {
    $validated = $request->validate([
        'fcm_token' => ['required', 'string', 'max:4096'],
        'target_app' => ['nullable', 'in:customer'],
    ]);

    $token = trim((string) $validated['fcm_token']);
    foreach (['fcm_token', 'customer_fcm_token', 'restaurant_fcm_token', 'driver_fcm_token'] as $column) {
        User::query()->where($column, $token)->update([$column => null]);
    }

    $request->user()->update([
        'fcm_token' => null,
        'customer_fcm_token' => $token,
    ]);

    return response()->json([
        'success' => true,
        'message' => 'PWA push token registered successfully.',
    ]);
})->middleware(['auth', 'throttle:20,1'])->name('storefront.pwa.fcm-token.store');

Route::post('/visitor-track', [WebVisitTrackController::class, 'store'])
    ->middleware('throttle:60,1')
    ->name('visitor-track.store');

// ==================== API ROUTES (Public) ====================
Route::prefix('api')->group(function () {
    // Categories and Collections
    Route::get('/categories', [HomeController::class, 'getCategories']);
    Route::get('/collections', [HomeController::class, 'getCollections']);
    Route::get('/popular-cities', [HomeController::class, 'getPopularCities']);

    // Restaurant Search
    Route::get('/restaurants/search', [HomeController::class, 'searchRestaurants']);
    Route::get('/restaurants/featured', [HomeController::class, 'getFeaturedRestaurants']);

    // Geolocation
    Route::get('/geocode', [HomeController::class, 'geocode']);
});

    Route::get('/support', [App\Http\Controllers\Customer\SupportController::class, 'index'])->name('support.index');
    Route::get('/support/create', [App\Http\Controllers\Customer\SupportController::class, 'create'])->name('support.create');
    Route::post('/support', [App\Http\Controllers\Customer\SupportController::class, 'store'])->name('support.store');
    Route::get('/support/{id}', [App\Http\Controllers\Customer\SupportController::class, 'show'])->name('support.show');
    Route::post('/support/{id}/reply', [App\Http\Controllers\Customer\SupportController::class, 'reply'])->name('support.reply');
    Route::put('/support/{id}/status', [App\Http\Controllers\Customer\SupportController::class, 'updateStatus'])->name('support.update-status');
    Route::post('/support/{id}/assign', [App\Http\Controllers\Customer\SupportController::class, 'assign'])->name('support.assign');
    Route::post('/support/bulk-update', [App\Http\Controllers\Customer\SupportController::class, 'bulkUpdate'])->name('support.bulk-update');
    Route::delete('/support/{id}', [App\Http\Controllers\Customer\SupportController::class, 'destroy'])->name('support.destroy');
// ==================== RESTAURANT DETAIL PAGE ====================
Route::get('/restaurants/{id}', [HomeController::class, 'showRestaurant'])->name('restaurant.show');
Route::get('/grocery', fn () => redirect()->route('storefront.home', ['service' => 'grocery']))->name('pwa.grocery.index');
Route::get('/grocery/categories', fn () => redirect()->route('storefront.search', ['service' => 'grocery']))->name('pwa.grocery.categories');
Route::get('/grocery/stores/{store}', function (\App\Models\Restaurant $store) {
    return redirect()->route('storefront.stores.show', ['store' => $store->slug ?: $store->id, 'service' => 'grocery']);
})->name('pwa.grocery.store');
Route::middleware('auth')->group(function () {
    Route::get('/my-orders', [StorefrontController::class, 'orders'])->name('storefront.orders.index');
    Route::get('/my-orders/{order}', [StorefrontController::class, 'order'])->name('storefront.orders.show');
    Route::get('/my-orders/{order}/track', [StorefrontController::class, 'tracking'])->name('storefront.orders.tracking');
    Route::match(['post', 'patch'], '/my-orders/{order}/reschedule', fn () => back())->name('storefront.orders.reschedule');
    Route::post('/my-orders/{order}/prescriptions', fn () => back())->name('storefront.orders.prescriptions.store');
    Route::post('/my-orders/{order}/quantity-changes/accept', fn () => back())->name('storefront.orders.quantity-changes.accept');
    Route::post('/my-orders/{order}/quantity-changes/cancel', fn () => back())->name('storefront.orders.quantity-changes.cancel');
    Route::post('/my-orders/{order}/review', fn () => back())->name('storefront.orders.review.store');
    Route::post('/my-orders/{order}/chat', fn () => back())->name('storefront.orders.chat.reply');
    Route::get('/account', [StorefrontController::class, 'profile'])->name('storefront.profile');
    Route::get('/account/edit', fn () => redirect()->route('profile.edit'))->name('storefront.profile.edit');
    Route::get('/account/{feature}', fn (string $feature) => view()->exists('storefront.account-feature') ? view('storefront.account-feature', ['feature' => $feature, 'wishlistProducts' => collect(), 'storefrontQuery' => []]) : redirect()->route('profile.edit'))->name('storefront.account.feature');
    Route::post('/wishlist/{product}', fn () => response()->json(['success' => true]))->name('storefront.wishlist.toggle');
    Route::get('/storefront-wallet', [StorefrontController::class, 'wallet'])->name('storefront.wallet');
    Route::get('/storefront-notifications', fn () => redirect()->route('profile.edit'))->name('storefront.notifications');
    Route::get('/storefront-support', fn () => redirect()->route('support.index'))->name('storefront.support');
    Route::post('/storefront-support/tickets', fn () => redirect()->route('support.create'))->name('storefront.support.tickets.store');
    Route::get('/storefront-help', fn () => redirect()->route('support.index'))->name('storefront.help');
    Route::get('/storefront-contact', fn () => redirect()->route('support.create'))->name('storefront.contact');
    Route::get('/become-a-seller', [StorefrontController::class, 'sellerApplication'])->name('storefront.seller-application');
    Route::post('/become-a-seller', [StorefrontController::class, 'storeSellerApplication'])->name('storefront.seller-application.store');

});

// Partner Registration Routes
Route::get('/partner/register', [PartnerController::class, 'showRegistrationForm'])->name('partner.register');
Route::post('/partner/register-submit', [PartnerController::class, 'submitRegistration'])->name('partner.register.submit')->middleware('throttle:6,1');
Route::get('/partner/status/{applicationNumber}', [PartnerController::class, 'getApplicationStatus'])->name('partner.status');

Route::post('/webhooks/razorpay/payout', RazorpayWebhookController::class)->name('webhooks.razorpay.payout');
Route::post('/webhooks/stripe/payout', StripeWebhookController::class)->name('webhooks.stripe.payout');
Route::post('/webhooks/cashfree/payout', CashfreeWebhookController::class)->name('webhooks.cashfree.payout');
Route::post('/webhooks/paystack/payout', PaystackWebhookController::class)->name('webhooks.paystack.payout');
Route::match(['get', 'post'], '/webhook/{gateway}', OrderPaymentWebhookController::class)
    ->whereIn('gateway', [
        'razorpay', 'cashfree', 'stripe',
        'sslcommerz', 'senangpay', 'bkash', 'skrill', 'mollie', 'mercadopago',
    ])
    ->name('webhooks.order-payments');

// Auth routes
require __DIR__.'/auth.php';

// No auth middleware here by design: a fresh install has no user accounts
// yet, so gating these behind login is a deadlock (login itself redirects
// back to /install while not yet installed). Each action instead checks
// InstallController::isInstalled() itself and refuses to run once a prior
// install has already completed - see F08 in project-review/FINDINGS.md.
Route::get('/install', [InstallController::class, 'show'])->name('install.show');
Route::post('/install/license', [InstallController::class, 'verifyLicense'])->name('install.license');
Route::post('/install/database', [InstallController::class, 'setupDatabase'])->name('install.database');
Route::get('/install/complete', [InstallController::class, 'complete'])->name('install.complete');

Route::middleware(['auth'])->get('/dashboard', function () {
    return redirect()->route(LoginDestination::routeName(auth()->user()));
})->name('dashboard');

// Gateway "Connect" OAuth flow (Mollie Connect / Mercado Pago Split Payments) — role-agnostic
// since both restaurant owners (web panel) and drivers (opened from the Flutter app as a
// webview) need to link their own gateway account for automated split payouts.
Route::middleware(['auth'])->prefix('gateway-connect')->name('gateway-connect.')->group(function () {
    Route::get('/{provider}/authorize', [GatewayConnectController::class, 'connect'])->name('authorize');
    Route::get('/{provider}/callback', [GatewayConnectController::class, 'callback'])->name('callback');
    Route::post('/{provider}/disconnect', [GatewayConnectController::class, 'disconnect'])->name('disconnect');
});

Route::middleware(['auth', 'role:branch_owner|branch_manager|branch_staff'])->prefix('branch-panel')->name('branch.')->group(function () {
    Route::get('/dashboard', [BranchDashboardController::class, 'index'])->name('dashboard');
    Route::get('/orders', [BranchDashboardController::class, 'orders'])->name('orders');
    Route::get('/orders/export', [BranchDashboardController::class, 'exportOrders'])->name('orders.export');
    Route::get('/orders/{order}', [BranchDashboardController::class, 'showOrder'])->name('orders.show');
    Route::post('/orders/{order}/assign-driver', [BranchDashboardController::class, 'assignOrderDriver'])->name('orders.assign-driver');
    Route::post('/orders/{order}/parcel/vehicle-type', [BranchDashboardController::class, 'updateOrderParcelVehicleType'])->name('orders.parcel.vehicle-type');
    Route::get('/restaurants/create', [BranchDashboardController::class, 'createRestaurant'])->name('restaurants.create');
    Route::post('/restaurants', [BranchDashboardController::class, 'storeRestaurant'])->name('restaurants.store');
    Route::get('/restaurants/{restaurant}', [BranchDashboardController::class, 'showRestaurant'])->name('restaurants.show');
    Route::get('/restaurants/{restaurant}/edit', [BranchDashboardController::class, 'editRestaurant'])->name('restaurants.edit');
    Route::put('/restaurants/{restaurant}', [BranchDashboardController::class, 'updateRestaurant'])->name('restaurants.update');
    Route::post('/restaurants/{restaurant}/approve', [BranchDashboardController::class, 'approveRestaurant'])->name('restaurants.approve');
    Route::get('/restaurants', [BranchDashboardController::class, 'restaurants'])->name('restaurants');
    Route::get('/drivers/create', [BranchDashboardController::class, 'createDriver'])->name('drivers.create');
    Route::post('/drivers', [BranchDashboardController::class, 'storeDriver'])->name('drivers.store');
    Route::get('/drivers/{driver}/edit', [BranchDashboardController::class, 'editDriver'])->name('drivers.edit');
    Route::put('/drivers/{driver}', [BranchDashboardController::class, 'updateDriver'])->name('drivers.update');
    Route::get('/drivers', [BranchDashboardController::class, 'drivers'])->name('drivers');
    Route::prefix('cash-collections')->name('cash-collections.')->group(function () {
        Route::get('/', [BranchDriverCashCollectionController::class, 'index'])->name('index');
        Route::get('/export', [BranchDriverCashCollectionController::class, 'export'])->name('export');
        Route::get('/create', [BranchDriverCashCollectionController::class, 'create'])->name('create');
        Route::post('/', [BranchDriverCashCollectionController::class, 'store'])->name('store');
        Route::get('/{batch}', [BranchDriverCashCollectionController::class, 'show'])->name('show');
        Route::post('/{batch}/void', [BranchDriverCashCollectionController::class, 'void'])->name('void');
    });
    Route::get('/territories', [BranchDashboardController::class, 'zones'])->name('zones');
    Route::get('/wallet', [BranchDashboardController::class, 'wallet'])->name('wallet');
    Route::get('/wallet/export', [BranchDashboardController::class, 'exportWallet'])->name('wallet.export');
    Route::post('/wallet/withdrawals', [BranchDashboardController::class, 'requestWithdrawal'])->name('wallet.withdrawals.store');
    Route::get('/settlements', [BranchDashboardController::class, 'settlements'])->name('settlements');
    Route::post('/settlements', [BranchDashboardController::class, 'storeSettlement'])->name('settlements.store');
    Route::get('/reports', [BranchDashboardController::class, 'reports'])->name('reports');
    Route::get('/reports/export', [BranchDashboardController::class, 'exportReports'])->name('reports.export');
    Route::get('/settings', [BranchDashboardController::class, 'settings'])->name('settings');
    Route::put('/settings', [BranchDashboardController::class, 'updateSettings'])->name('settings.update');
    Route::post('/settings/staff', [BranchDashboardController::class, 'storeStaff'])->name('settings.staff.store');
    Route::put('/settings/staff/{staff}', [BranchDashboardController::class, 'updateStaff'])->name('settings.staff.update');
    Route::get('/tickets', [BranchDashboardController::class, 'tickets'])->name('tickets');
    Route::post('/tickets', [BranchDashboardController::class, 'storeTicket'])->name('tickets.store');
});

// Customer routes
Route::middleware(['auth'])->prefix('customer')->name('customer.')->group(function () {
    // Orders
    Route::get('/orders', [App\Http\Controllers\Customer\OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{id}', [App\Http\Controllers\Customer\OrderController::class, 'show'])->name('orders.show');
    Route::get('/orders/{id}/track', [App\Http\Controllers\Customer\OrderController::class, 'track'])->name('orders.track');
    Route::post('/orders/{id}/reorder', [App\Http\Controllers\Customer\OrderController::class, 'reorder'])->name('orders.reorder');
    Route::post('/orders/{id}/cancel', [App\Http\Controllers\Customer\OrderController::class, 'cancel'])->name('orders.cancel');

    // Addresses
    Route::get('/addresses', [App\Http\Controllers\Customer\AddressController::class, 'index'])->name('addresses.index');
    Route::post('/addresses', [App\Http\Controllers\Customer\AddressController::class, 'store'])->name('addresses.store');
    Route::put('/addresses/{id}', [App\Http\Controllers\Customer\AddressController::class, 'update'])->name('addresses.update');
    Route::delete('/addresses/{id}', [App\Http\Controllers\Customer\AddressController::class, 'destroy'])->name('addresses.destroy');
    Route::post('/addresses/{id}/default', [App\Http\Controllers\Customer\AddressController::class, 'setDefault'])->name('addresses.set-default');

    // Customer support alias route
    Route::redirect('/support', '/support')->name('support.index');
});

// Checkout routes
Route::middleware('auth')->group(function () {
    Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout.index');
    Route::post('/checkout', [CheckoutController::class, 'process'])->name('checkout.process');
    Route::post('/checkout/summary', [CheckoutController::class, 'summary'])->name('checkout.summary');
    Route::post('/checkout/payment/verify', [CheckoutController::class, 'verifyPayment'])->name('checkout.payment.verify');
    Route::post('/checkout/payment/fail', [CheckoutController::class, 'markPaymentFailed'])->name('checkout.payment.fail');
    Route::get('/payment/stripe/success/{order}', [CheckoutController::class, 'stripeSuccess'])->name('payment.stripe.success');
    Route::get('/payment/stripe/cancel/{order}', [CheckoutController::class, 'stripeCancel'])->name('payment.stripe.cancel');
});

Route::match(['get', 'post'], '/payment/web/{provider}/{order}/return', [CheckoutController::class, 'webGatewayReturn'])
    ->name('payment.web.return');
Route::match(['get', 'post'], '/payment/web/{provider}/{order}/cancel', [CheckoutController::class, 'webGatewayCancel'])
    ->name('payment.web.cancel');

Route::post('/checkout/coupon/apply', [CheckoutController::class, 'applyCoupon'])
    ->middleware('auth')
    ->name('coupon.apply');

// ==================== SUPER ADMIN ROUTES ====================
Route::middleware(['auth', 'role:super_admin|admin'])->prefix('admin')->name('admin.')->group(function () {

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Branch Management
    Route::get('/branches/users', [BranchController::class, 'users'])->name('branches.users');
    Route::post('/branches/users', [BranchController::class, 'storeUser'])->name('branches.users.store');
    Route::put('/branches/users/{membership}', [BranchController::class, 'updateUser'])->name('branches.users.update');
    Route::get('/branches/wallets', [BranchController::class, 'wallets'])->name('branches.wallets');
    Route::get('/branches/settlements', [BranchController::class, 'settlements'])->name('branches.settlements');
    Route::post('/branches/settlements/generate', [BranchController::class, 'generateSettlement'])->name('branches.settlements.generate');
    Route::post('/branches/settlements/{settlement}/approve', [BranchController::class, 'approveSettlement'])->name('branches.settlements.approve');
    Route::get('/branches/payouts', [BranchController::class, 'payouts'])->name('branches.payouts');
    Route::post('/branches/payouts/{payout}/paid', [BranchController::class, 'markPayoutPaid'])->name('branches.payouts.paid');
    Route::get('/branches/territories', [BranchController::class, 'zones'])->name('branches.zones');
    Route::post('/branches/territories', [BranchController::class, 'storeZone'])->name('branches.zones.store');
    Route::get('/branches/reports', [BranchController::class, 'reports'])->name('branches.reports');
    Route::get('/branches/audit-logs', [BranchController::class, 'auditLogs'])->name('branches.audit-logs');
    Route::post('/branches/transfer', [BranchController::class, 'transfer'])->name('branches.transfer');
    Route::get('/branches/tickets', [BranchController::class, 'tickets'])->name('branches.tickets');
    Route::post('/branches/tickets', [BranchController::class, 'storeTicket'])->name('branches.tickets.store');
    Route::resource('branches', BranchController::class);


    // Services Management
    Route::get('/services', [ServiceController::class, 'index'])->name('services.index');
    Route::get('/services/create', [ServiceController::class, 'create'])->name('services.create');
    Route::post('/services', [ServiceController::class, 'store'])->name('services.store');
    Route::get('/services/{service}/edit', [ServiceController::class, 'edit'])->name('services.edit');
    Route::put('/services/{service}', [ServiceController::class, 'update'])->name('services.update');
    Route::delete('/services/{service}', [ServiceController::class, 'destroy'])->name('services.destroy');
    Route::patch('/services/{service}/toggle', [ServiceController::class, 'toggleActive'])->name('services.toggle');
    Route::patch('/services/{service}/default', [ServiceController::class, 'setDefault'])->name('services.default');

    // ── Panel switcher + separate Ride & Parcel / Service Booking panels ──
    Route::post('/panel/switch', [\App\Http\Controllers\Admin\Panel\PanelSwitchController::class, 'switch'])->name('panel.switch');

    Route::middleware('service.enabled:parcel')->group(function () {
        Route::prefix('ride-panel')->name('ride-panel.')->group(function () {
            $c = \App\Http\Controllers\Admin\Panel\RidePanelController::class;
            Route::get('/', [$c, 'dashboard'])->name('dashboard');
            Route::get('/rides', [$c, 'rides'])->name('rides');
            Route::get('/rides/{rideBooking}', [$c, 'rideShow'])->name('rides.show')->whereNumber('rideBooking');
            Route::get('/rentals', [$c, 'rentals'])->name('rentals');
            Route::patch('/bookings/{rideBooking}', [$c, 'updateBooking'])->name('bookings.update');
            Route::get('/parcels', [$c, 'parcels'])->name('parcels');
            Route::get('/parcels/{parcel}', [$c, 'parcelShow'])->name('parcels.show')->whereNumber('parcel');
            Route::get('/vehicles', [$c, 'vehicles'])->name('vehicles');
            Route::get('/ride-types', [$c, 'rideTypes'])->name('ride-types');
            Route::get('/ride-types/new', [$c, 'rideTypeForm'])->name('ride-types.create');
            Route::get('/ride-types/{rideVehicleType}', [$c, 'rideTypeShow'])->name('ride-types.show')->whereNumber('rideVehicleType');
            Route::get('/ride-types/{rideVehicleType}/edit', [$c, 'rideTypeForm'])->name('ride-types.edit')->whereNumber('rideVehicleType');
            Route::get('/parcel-types', [$c, 'parcelTypes'])->name('parcel-types');
            Route::get('/parcel-types/new', [$c, 'parcelTypeForm'])->name('parcel-types.create');
            Route::get('/parcel-types/{parcelVehicleType}', [$c, 'parcelTypeShow'])->name('parcel-types.show')->whereNumber('parcelVehicleType');
            Route::get('/parcel-types/{parcelVehicleType}/edit', [$c, 'parcelTypeForm'])->name('parcel-types.edit')->whereNumber('parcelVehicleType');
            $dr = \App\Http\Controllers\Admin\Panel\DriverVehicleReviewController::class;
            Route::get('/driver-vehicles', [$dr, 'index'])->name('driver-vehicles');
            Route::get('/driver-vehicles/{driverVehicle}', [$dr, 'show'])->name('driver-vehicles.show')->whereNumber('driverVehicle');
            Route::post('/driver-vehicles/{driverVehicle}/approve', [$dr, 'approve'])->name('driver-vehicles.approve')->whereNumber('driverVehicle');
            Route::post('/driver-vehicles/{driverVehicle}/reject', [$dr, 'reject'])->name('driver-vehicles.reject')->whereNumber('driverVehicle');
            Route::post('/driver-vehicles/{driverVehicle}/suspend', [$dr, 'suspend'])->name('driver-vehicles.suspend')->whereNumber('driverVehicle');
            Route::post('/driver-vehicles/{driverVehicle}/reinstate', [$dr, 'reinstate'])->name('driver-vehicles.reinstate')->whereNumber('driverVehicle');
            Route::post('/driver-vehicles/{driverVehicle}/reviewed', [$dr, 'reviewed'])->name('driver-vehicles.reviewed')->whereNumber('driverVehicle');
            Route::post('/driver-vehicle-documents/{document}/approve', [$dr, 'approveDocument'])->name('driver-vehicles.documents.approve')->whereNumber('document');
            Route::post('/driver-vehicle-documents/{document}/reject', [$dr, 'rejectDocument'])->name('driver-vehicles.documents.reject')->whereNumber('document');
            $vs = \App\Http\Controllers\Admin\Panel\DriverVehicleSetupController::class;
            Route::get('/vehicle-classes', [$vs, 'classes'])->name('vehicle-classes');
            Route::get('/vehicle-classes/new', [$vs, 'classForm'])->name('vehicle-classes.create');
            Route::post('/vehicle-classes', [$vs, 'classStore'])->name('vehicle-classes.store');
            Route::get('/vehicle-classes/{vehicleClass}', [$vs, 'classShow'])->name('vehicle-classes.show')->whereNumber('vehicleClass');
            Route::get('/vehicle-classes/{vehicleClass}/edit', [$vs, 'classForm'])->name('vehicle-classes.edit')->whereNumber('vehicleClass');
            Route::put('/vehicle-classes/{vehicleClass}', [$vs, 'classUpdate'])->name('vehicle-classes.update')->whereNumber('vehicleClass');
            Route::delete('/vehicle-classes/{vehicleClass}', [$vs, 'classDestroy'])->name('vehicle-classes.destroy')->whereNumber('vehicleClass');
            Route::put('/document-types/settings', [$vs, 'docSettings'])->name('document-types.settings');
            Route::get('/document-types', [$vs, 'docTypes'])->name('document-types');
            Route::get('/document-types/new', [$vs, 'docTypeForm'])->name('document-types.create');
            Route::post('/document-types', [$vs, 'docTypeStore'])->name('document-types.store');
            Route::get('/document-types/{documentType}/edit', [$vs, 'docTypeForm'])->name('document-types.edit')->whereNumber('documentType');
            Route::put('/document-types/{documentType}', [$vs, 'docTypeUpdate'])->name('document-types.update')->whereNumber('documentType');
            Route::delete('/document-types/{documentType}', [$vs, 'docTypeDestroy'])->name('document-types.destroy')->whereNumber('documentType');
            $m = \App\Http\Controllers\Admin\Panel\RideMoneyController::class;
            Route::get('/earnings', [$m, 'earnings'])->name('earnings');
            Route::post('/earnings/{settlement}/collected', [$m, 'collected'])->name('earnings.collected')->whereNumber('settlement');
            Route::get('/withdrawals', [$m, 'withdrawals'])->name('withdrawals');
            Route::get('/withdrawals/{withdrawal}', [$m, 'withdrawalShow'])->name('withdrawals.show')->whereNumber('withdrawal');
            Route::post('/withdrawals/{withdrawal}/pay', [$m, 'pay'])->name('withdrawals.pay')->whereNumber('withdrawal');
            Route::post('/withdrawals/{withdrawal}/reject', [$m, 'reject'])->name('withdrawals.reject')->whereNumber('withdrawal');
            Route::get('/money-settings', [$m, 'settings'])->name('money-settings');
            Route::put('/money-settings', [$m, 'saveSettings'])->name('money-settings.save');
            Route::get('/packages', [$c, 'packages'])->name('packages');
            Route::get('/packages/new', [$c, 'packageForm'])->name('packages.create');
            Route::get('/packages/{package}', [$c, 'packageShow'])->name('packages.show')->whereNumber('package');
            Route::get('/packages/{package}/edit', [$c, 'packageForm'])->name('packages.edit')->whereNumber('package');
            Route::post('/packages', [$c, 'storePackage'])->name('packages.store');
            Route::put('/packages/{package}', [$c, 'updatePackage'])->name('packages.update');
            Route::delete('/packages/{package}', [$c, 'destroyPackage'])->name('packages.destroy');
        });
        Route::post('/ride-vehicle-types', [\App\Http\Controllers\Admin\RideVehicleTypeController::class, 'store'])->name('ride-vehicle-types.store');
        Route::put('/ride-vehicle-types/{rideVehicleType}', [\App\Http\Controllers\Admin\RideVehicleTypeController::class, 'update'])->name('ride-vehicle-types.update');
        Route::delete('/ride-vehicle-types/{rideVehicleType}', [\App\Http\Controllers\Admin\RideVehicleTypeController::class, 'destroy'])->name('ride-vehicle-types.destroy');
    });

    Route::middleware('service.enabled:services')->prefix('service-panel')->name('service-panel.')->group(function () {
        $c = \App\Http\Controllers\Admin\Panel\ServicePanelController::class;
        Route::get('/', [$c, 'dashboard'])->name('dashboard');
        Route::get('/health', [\App\Modules\ServiceBooking\Http\Controllers\Admin\HealthController::class, 'index'])->name('health');
        require app_path('Modules/ServiceBooking/routes/admin.php');
        Route::get('/bookings', [$c, 'bookings'])->name('bookings');
        Route::patch('/bookings/{booking}', [$c, 'updateBooking'])->name('bookings.update');
        Route::get('/categories', [$c, 'categories'])->name('categories');
        Route::post('/categories', [$c, 'storeCategory'])->name('categories.store');
        Route::put('/categories/{category}', [$c, 'updateCategory'])->name('categories.update');
        Route::delete('/categories/{category}', [$c, 'destroyCategory'])->name('categories.destroy');
        Route::get('/catalog', [$c, 'catalog'])->name('catalog');
        Route::post('/catalog', [$c, 'storeItem'])->name('catalog.store');
        Route::put('/catalog/{item}', [$c, 'updateItem'])->name('catalog.update');
        Route::delete('/catalog/{item}', [$c, 'destroyItem'])->name('catalog.destroy');
        Route::get('/professionals', [$c, 'professionals'])->name('professionals');
        Route::post('/professionals', [$c, 'storePro'])->name('professionals.store');
        Route::put('/professionals/{pro}', [$c, 'updatePro'])->name('professionals.update');
        Route::delete('/professionals/{pro}', [$c, 'destroyPro'])->name('professionals.destroy');
        Route::get('/slots', [$c, 'slots'])->name('slots');
        Route::post('/slots', [$c, 'storeSlot'])->name('slots.store');
        Route::put('/slots/{slot}', [$c, 'updateSlot'])->name('slots.update');
        Route::delete('/slots/{slot}', [$c, 'destroySlot'])->name('slots.destroy');
    });

    // Restaurants Management
    Route::get('/restaurants/template', [RestaurantController::class, 'downloadTemplate'])->name('restaurants.template');
    Route::post('/restaurants/bulk-upload', [RestaurantController::class, 'bulkUpload'])->name('restaurants.bulk-upload');
    Route::resource('restaurants', RestaurantController::class);
    Route::resource('restaurant-tags', \App\Http\Controllers\Admin\RestaurantTagController::class)->except(['show']);
    Route::post('/restaurants/{restaurant}/toggle-status', [RestaurantController::class, 'toggleStatus'])->name('restaurants.toggle-status');

    // Orders Management
    Route::get('/orders/statistics', [OrderController::class, 'statistics'])->name('orders.statistics');
    Route::get('/orders/export', [OrderController::class, 'export'])->name('orders.export');
    Route::post('/orders/bulk-status', [OrderController::class, 'bulkUpdateStatus'])->name('orders.bulk-status');
    Route::resource('orders', OrderController::class)->only(['index', 'show']);
    Route::resource('reports', ReportController::class);
    Route::get('/web-tracking', [AdminWebVisitTrackController::class, 'index'])->name('web-tracking.index');
    Route::put('/orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.update-status');
    Route::post('/orders/{order}/assign-driver', [OrderController::class, 'assignDriver'])->name('orders.assign-driver');
    Route::post('/orders/{order}/parcel/vehicle-type', [OrderController::class, 'updateParcelVehicleType'])->name('orders.parcel.vehicle-type');
    Route::get('/orders/{order}/available-drivers', [OrderController::class, 'getAvailableDrivers'])->name('orders.available-drivers');
    Route::get('/orders/{order}/invoice', [OrderController::class, 'invoice'])->name('orders.invoice');
    Route::post('/orders/{order}/refund', [OrderController::class, 'processRefund'])->name('orders.refund');
    Route::get('/pos', [PosController::class, 'index'])->name('pos.index');
    Route::post('/pos', [PosController::class, 'store'])->name('pos.store');
    Route::get('/pos/store-products/{restaurant}', [PosController::class, 'storeProducts'])->name('pos.store-products');
    Route::get('/reviews', [ReviewController::class, 'index'])->name('reviews.index');
    Route::patch('/reviews/{review}/status', [ReviewController::class, 'updateStatus'])->name('reviews.status');

    // Users Management
    Route::prefix('customers')->name('customers.')->group(function () {
        Route::get('/', [UserController::class, 'customers'])->name('index');
    });

    Route::prefix('vendors')->name('vendors.')->group(function () {
        Route::get('/', [UserController::class, 'vendors'])->name('index');
    });

    Route::get('/users/template', [UserController::class, 'downloadTemplate'])->name('users.template');
    Route::get('/users/export', [UserController::class, 'export'])->name('users.export');
    Route::post('/users/bulk-upload', [UserController::class, 'bulkUpload'])->name('users.bulk-upload');
    Route::resource('users', UserController::class);
    Route::post('/users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('users.toggle-status');

    // Drivers Management
    Route::resource('drivers', DriverController::class);
    Route::get('/drivers/{driver}/wallet-transactions', [DriverController::class, 'walletTransactions'])->name('drivers.wallet-transactions');
    Route::get('/drivers/{driver}/orders-history', [DriverController::class, 'ordersHistory'])->name('drivers.orders-history');
    Route::get('/drivers/{driver}/cash-collection', [DriverCashCollectionController::class, 'createForDriver'])->name('drivers.cash-collection');
    Route::prefix('driver-cash-collections')->name('driver-cash-collections.')->group(function () {
        Route::get('/', [DriverCashCollectionController::class, 'index'])->name('index');
        Route::get('/export', [DriverCashCollectionController::class, 'export'])->name('export');
        Route::get('/create', [DriverCashCollectionController::class, 'create'])->name('create');
        Route::post('/', [DriverCashCollectionController::class, 'store'])->name('store');
        Route::get('/{batch}', [DriverCashCollectionController::class, 'show'])->name('show');
        Route::post('/{batch}/void', [DriverCashCollectionController::class, 'void'])->name('void');
    });

    // Language management UI (upload / download JSON)
    Route::get('/languages', [\App\Http\Controllers\LanguageController::class, 'index'])->name('languages.index');
    Route::get('/languages/extract/download', [\App\Http\Controllers\LanguageController::class, 'extractDownload'])->name('languages.extract-download');
    Route::get('/languages/download/{locale}', [\App\Http\Controllers\LanguageController::class, 'download'])->name('languages.download');
    Route::post('/languages/upload', [\App\Http\Controllers\LanguageController::class, 'upload'])->name('languages.upload');
    Route::delete('/languages/{locale}', [\App\Http\Controllers\LanguageController::class, 'destroy'])->name('languages.destroy');
    Route::get('/drivers/{driver}/orders/{order}', [DriverController::class, 'orderDetails'])->name('drivers.order-details');
    Route::post('/drivers/{driver}/wallet/topup', [DriverController::class, 'topupWallet'])->name('drivers.wallet-topup');
    Route::post('/drivers/{driver}/toggle-status', [DriverController::class, 'toggleStatus'])->name('drivers.toggle-status');

    // Drivers asking to work in Delivery or Ride and Parcel
    $dsr = \App\Http\Controllers\Admin\DriverServiceRequestController::class;
    $ct = \App\Http\Controllers\Admin\ContentTranslationController::class;
    Route::get('/content-translations', [$ct, 'index'])->name('content-translations.index');
    Route::get('/content-translations/new', [$ct, 'create'])->name('content-translations.create');
    Route::post('/content-translations', [$ct, 'store'])->name('content-translations.store');
    Route::put('/content-translations', [$ct, 'update'])->name('content-translations.update');
    Route::delete('/content-translations/{translation}', [$ct, 'destroy'])->name('content-translations.destroy')->whereNumber('translation');
    Route::get('/driver-requests', [$dsr, 'index'])->name('driver-requests.index');
    Route::get('/driver-requests/{serviceRequest}', [$dsr, 'show'])->name('driver-requests.show')->whereNumber('serviceRequest');
    Route::post('/driver-requests/{serviceRequest}/approve', [$dsr, 'approve'])->name('driver-requests.approve')->whereNumber('serviceRequest');
    Route::post('/driver-requests/{serviceRequest}/reject', [$dsr, 'reject'])->name('driver-requests.reject')->whereNumber('serviceRequest');

    // Fleet Management
    Route::get('/fleet', [FleetController::class, 'dashboard'])->name('fleet.dashboard');

    // Gigs Management
    Route::resource('gigs', GigController::class);
    Route::post('/gigs/bulk', [GigController::class, 'bulkCreate'])->name('gigs.bulk-create');

    // Delivery Areas Management
    Route::resource('delivery-areas', DeliveryAreaController::class);

    // Payouts Management
    Route::get('/payouts/data', [PayoutController::class, 'data'])->name('payouts.data');
    Route::get('/payouts/export', [PayoutController::class, 'export'])->name('payouts.export');
    Route::get('/payouts/failed', [PayoutController::class, 'failed'])->name('payouts.failed');
    Route::post('/payouts/bulk-process', [PayoutController::class, 'bulkProcess'])->name('payouts.bulk-process');
    Route::resource('payouts', PayoutController::class);
    Route::post('/payouts/restaurant/generate', [PayoutController::class, 'generateRestaurantPayouts'])->name('payouts.generate-restaurant');
    Route::post('/payouts/driver/generate', [PayoutController::class, 'generateDriverPayouts'])->name('payouts.generate-driver');
    Route::post('/payouts/generate-restaurant', [PayoutController::class, 'generateRestaurantPayouts']);
    Route::post('/payouts/generate-driver', [PayoutController::class, 'generateDriverPayouts']);
    Route::post('/payouts/{payout}/process', [PayoutController::class, 'process'])->name('payouts.process');
    Route::post('/payouts/process/{payout}', [PayoutController::class, 'process']);
    Route::post('/payouts/retry/{payout}', [PayoutController::class, 'retry'])->name('payouts.retry');
    Route::get('/payouts/{payout}/status', [PayoutController::class, 'status'])->name('payouts.status');
    Route::post('/payouts/{payout}/deduction/revoke', [PayoutController::class, 'revokeDeduction'])->name('payouts.deductions.revoke');
    Route::post('/payouts/{payout}/revoke-deduction', [PayoutController::class, 'revokeDeduction']);
    Route::post('/payout-settings', [PayoutController::class, 'updateSettings'])->name('payouts.settings');
    Route::get('/wallets', [WalletController::class, 'index'])->name('wallets.index');
    Route::post('/wallets/top-up', [WalletController::class, 'topUp'])->name('wallets.top-up');
    Route::get('/wallets/users/search', [WalletController::class, 'users'])->name('wallets.users');
    Route::resource('gift-cards', GiftCardController::class)->except(['create', 'show', 'edit']);
    Route::get('/vendors/{vendorType}/{vendorId}/bank-details', [VendorBankController::class, 'show'])->name('vendors.bank-details.show');
    Route::post('/vendors/{vendorType}/{vendorId}/bank-details', [VendorBankController::class, 'store'])->name('vendors.bank-details.store');
    Route::get('/vendors/{vendorId}/bank-details', [VendorBankController::class, 'showGeneric']);
    Route::post('/vendors/{vendorId}/bank-details', [VendorBankController::class, 'storeGeneric']);
    Route::post('/vendor-bank-accounts/{bankAccount}/test-transfer', [VendorBankController::class, 'testTransfer'])->name('vendors.bank-details.test');
    Route::get('/payout-settings', [PayoutSettingsController::class, 'edit'])->name('payout-settings.edit');
    Route::post('/payouts/settings', [PayoutSettingsController::class, 'update'])->name('payout-settings.update');
    Route::get('/payouts/balance/{gateway}', [PayoutSettingsController::class, 'balance'])->name('payout-settings.balance');
    Route::get('/restaurant-approvals', [RestaurantApprovalController::class, 'index'])->name('restaurant-approvals.index');
    Route::get('/restaurant-approvals/{locationRequest}/fssai-document', [RestaurantApprovalController::class, 'document'])->name('restaurant-approvals.document');
    Route::post('/restaurant-approvals/{locationRequest}/approve', [RestaurantApprovalController::class, 'approve'])->name('restaurant-approvals.approve');
    Route::post('/restaurant-approvals/{locationRequest}/reject', [RestaurantApprovalController::class, 'reject'])->name('restaurant-approvals.reject');

    Route::prefix('pharmacy')->name('pharmacy.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\PharmacyController::class, 'pharmacies'])->name('pharmacies');
        Route::post('/{restaurant}/approve', [\App\Http\Controllers\Admin\PharmacyController::class, 'approve'])->name('approve');
        Route::post('/{restaurant}/revoke', [\App\Http\Controllers\Admin\PharmacyController::class, 'revoke'])->name('revoke');
        Route::get('/prescriptions', [\App\Http\Controllers\Admin\PharmacyController::class, 'prescriptions'])->name('prescriptions');
        Route::get('/prescriptions/{prescription}', [\App\Http\Controllers\Admin\PharmacyController::class, 'showPrescription'])->name('prescriptions.show');
        Route::get('/prescription-files/{file}', [\App\Http\Controllers\Admin\PharmacyController::class, 'file'])->name('prescriptions.file');
        Route::get('/settings', [\App\Http\Controllers\Admin\PharmacyController::class, 'settings'])->name('settings');
        Route::post('/settings', [\App\Http\Controllers\Admin\PharmacyController::class, 'updateSettings'])->name('settings.update');
    });
    Route::get('/refunds', [RefundController::class, 'index'])->name('refunds.index');
    Route::post('/refunds', [RefundController::class, 'store'])->name('refunds.store');

    // Banners are now pictures owned by Home Layout Builder sections (no separate module).
    Route::resource('home-promos', HomePromoController::class)->except(['show'])->parameters(['home-promos' => 'homePromo']);
    Route::post('/home-promos/{homePromo}/toggle', [HomePromoController::class, 'toggle'])->name('home-promos.toggle');


    Route::prefix('promotion-engine')->name('promotion-engine.')->group(function () {
        Route::get('/', [PromotionEngineController::class, 'index'])->name('index');
        Route::get('/create', [PromotionEngineController::class, 'create'])->name('create');
        Route::post('/', [PromotionEngineController::class, 'store'])->name('store');
        Route::get('/analytics', [PromotionEngineController::class, 'analytics'])->name('analytics');
        Route::get('/coupons', [PromotionEngineController::class, 'coupons'])->name('coupons');
        Route::get('/logs', [PromotionEngineController::class, 'logs'])->name('logs');
        Route::get('/{promotion}/edit', [PromotionEngineController::class, 'edit'])->name('edit');
        Route::put('/{promotion}', [PromotionEngineController::class, 'update'])->name('update');
        Route::post('/{promotion}/toggle', [PromotionEngineController::class, 'toggle'])->name('toggle');
        Route::delete('/{promotion}', [PromotionEngineController::class, 'destroy'])->name('destroy');
    });

    // Partner Applications
    Route::get('/partner-applications', [PartnerApplicationController::class, 'index'])->name('partner-applications.index');
    Route::get('/partner-applications/create', [PartnerApplicationController::class, 'create'])->name('partner-applications.create');
    Route::post('/partner-applications', [PartnerApplicationController::class, 'store'])->name('partner-applications.store');
    Route::get('/partner-applications/{application}', [PartnerApplicationController::class, 'show'])->name('partner-applications.show');
    Route::get('/partner-applications/{application}/document/{field}', [PartnerApplicationController::class, 'document'])->name('partner-applications.document');
    Route::get('/partner-applications/{application}/edit', [PartnerApplicationController::class, 'edit'])->name('partner-applications.edit');
    Route::put('/partner-applications/{application}', [PartnerApplicationController::class, 'update'])->name('partner-applications.update');
    Route::post('/partner-applications/{application}/approve', [PartnerApplicationController::class, 'approve'])->name('partner-applications.approve');
    Route::post('/partner-applications/{application}/reject', [PartnerApplicationController::class, 'reject'])->name('partner-applications.reject');
    Route::delete('/partner-applications/{application}', [PartnerApplicationController::class, 'destroy'])->name('partner-applications.destroy');

    // Commission Settings
    Route::prefix('commissions')->group(function () {
        Route::get('/', [CommissionController::class, 'index'])->name('commissions');
        Route::put('/settings', [CommissionController::class, 'updateSettings'])->name('commissions.settings');
        Route::get('/payout-history', [CommissionController::class, 'payoutHistory'])->name('payouts.history');
        Route::post('/generate-payouts', [CommissionController::class, 'generatePayouts'])->name('payouts.generate');
        Route::post('/payouts/{id}/complete', [CommissionController::class, 'markPayoutCompleted'])->name('payouts.complete');
    });

    // Cuisine Management Routes
    Route::prefix('cuisines')->name('cuisines.')->group(function () {
        Route::get('/', [CuisineController::class, 'index'])->name('index');
        Route::get('/create', [CuisineController::class, 'create'])->name('create');
        Route::post('/', [CuisineController::class, 'store'])->name('store');
        Route::get('/{cuisine}/edit', [CuisineController::class, 'edit'])->name('edit');
        Route::put('/{cuisine}', [CuisineController::class, 'update'])->name('update');
        Route::delete('/{cuisine}', [CuisineController::class, 'destroy'])->name('destroy');
        Route::post('/{cuisine}/toggle-status', [CuisineController::class, 'toggleStatus'])->name('toggle-status');
        Route::post('/{cuisine}/toggle-popular', [CuisineController::class, 'togglePopular'])->name('toggle-popular');
        Route::post('/reorder', [CuisineController::class, 'reorder'])->name('reorder');
        Route::post('/bulk-import', [CuisineController::class, 'bulkImport'])->name('bulk-import');
        Route::get('/export', [CuisineController::class, 'export'])->name('export');
    });
    Route::resource('global-menu-categories', GlobalMenuCategoryController::class);
    Route::resource('brands', BrandController::class);
    Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
    Route::post('/products', [ProductController::class, 'store'])->name('products.store');
    Route::get('/products/{product}', [ProductController::class, 'show'])->name('products.show')->whereNumber('product');
    Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy')->whereNumber('product');
    $ca = \App\Http\Controllers\Admin\CatalogAttributeController::class;
    Route::get('/attributes', [$ca, 'index'])->name('attributes.index');
    Route::get('/attributes/new', [$ca, 'create'])->name('attributes.create');
    Route::post('/attributes', [$ca, 'store'])->name('attributes.store');
    Route::get('/attributes/{attribute}/edit', [$ca, 'edit'])->name('attributes.edit')->whereNumber('attribute');
    Route::put('/attributes/{attribute}', [$ca, 'update'])->name('attributes.update')->whereNumber('attribute');
    Route::delete('/attributes/{attribute}', [$ca, 'destroy'])->name('attributes.destroy')->whereNumber('attribute');
    Route::get('/attribute-sets/new', [$ca, 'createSet'])->name('attribute-sets.create');
    Route::post('/attribute-sets', [$ca, 'storeSet'])->name('attribute-sets.store');
    Route::get('/attribute-sets/{set}/edit', [$ca, 'editSet'])->name('attribute-sets.edit')->whereNumber('set');
    Route::put('/attribute-sets/{set}', [$ca, 'updateSet'])->name('attribute-sets.update')->whereNumber('set');
    Route::delete('/attribute-sets/{set}', [$ca, 'destroySet'])->name('attribute-sets.destroy')->whereNumber('set');
    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
    Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
    Route::get('/grocery-menu-approvals', [GroceryMenuApprovalController::class, 'index'])->name('grocery-menu-approvals.index');
    Route::put('/grocery-menu-approvals/{menuItem}', [GroceryMenuApprovalController::class, 'update'])->name('grocery-menu-approvals.update');
    Route::prefix('master-menu-items')->name('master-menu-items.')->group(function () {
        Route::get('/template', [MasterMenuItemController::class, 'downloadTemplate'])->name('template');
        Route::post('/bulk-upload', [MasterMenuItemController::class, 'bulkUpload'])->name('bulk-upload');
        Route::get('/', [MasterMenuItemController::class, 'index'])->name('index');
        Route::get('/create', [MasterMenuItemController::class, 'create'])->name('create');
        Route::post('/', [MasterMenuItemController::class, 'store'])->name('store');
        Route::get('/{masterMenuItem}/edit', [MasterMenuItemController::class, 'edit'])->name('edit');
        Route::put('/{masterMenuItem}', [MasterMenuItemController::class, 'update'])->name('update');
        Route::delete('/{masterMenuItem}', [MasterMenuItemController::class, 'destroy'])->name('destroy');
    });

    // Delivery Charges Settings
    Route::prefix('delivery-charges')->group(function () {
        Route::get('/', [DeliveryChargeController::class, 'index'])->name('delivery-charges');
        Route::put('/', [DeliveryChargeController::class, 'update'])->name('delivery-charges.update');
    });

    // Tax Settings
    Route::prefix('taxes')->group(function () {
        Route::get('/', [TaxController::class, 'index'])->name('taxes');
        Route::post('/', [TaxController::class, 'store'])->name('taxes.store');
        Route::put('/{id}', [TaxController::class, 'update'])->name('taxes.update');
        Route::delete('/{id}', [TaxController::class, 'destroy'])->name('taxes.destroy');
    });

    // Campaigns
    Route::resource('campaigns', CampaignController::class)->names('campaigns');
    Route::post('/settings/notifications/test-push', [PushNotificationController::class, 'sendTest'])
        ->name('settings.notifications.test-push');
    Route::resource('push-notifications', PushNotificationController::class)
        ->only(['index', 'create', 'store'])
        ->names('push-notifications');

    // Replaced legacy Home Section Management with HyperCom Home Layout Builder (per Service) + Product Card Builder
    Route::get('/home-sections', fn () => redirect()->route('admin.home-layouts.index'))->name('home-sections.index');
    Route::prefix('home-layouts')->name('home-layouts.')->group(function () {
        Route::get('/', [HomeLayoutController::class, 'index'])->name('index');
        Route::post('/', [HomeLayoutController::class, 'store'])->name('store');
        Route::get('/{homeLayout}/edit', [HomeLayoutController::class, 'edit'])->name('edit');
        Route::post('/{homeLayout}/save', [HomeLayoutController::class, 'save'])->name('save');
        Route::post('/{homeLayout}/preview', [HomeLayoutController::class, 'preview'])->name('preview');
        Route::post('/{homeLayout}/revert', [HomeLayoutController::class, 'revert'])->name('revert');
        Route::post('/{homeLayout}/duplicate', [HomeLayoutController::class, 'duplicate'])->name('duplicate');
        Route::post('/{homeLayout}/toggle', [HomeLayoutController::class, 'toggle'])->name('toggle');
        Route::post('/upload-image', [HomeLayoutController::class, 'uploadImage'])->name('upload-image');
        Route::post('/upload-media', [HomeLayoutController::class, 'uploadMedia'])->name('upload-media');
        Route::post('/templates', [HomeLayoutController::class, 'storeTemplate'])->name('templates.store');
        Route::delete('/templates/{template}', [HomeLayoutController::class, 'destroyTemplate'])->name('templates.destroy');
        Route::delete('/{homeLayout}', [HomeLayoutController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('product-cards')->name('product-cards.')->group(function () {
        Route::get('/', [ProductCardDesignController::class, 'index'])->name('index');
        Route::post('/', [ProductCardDesignController::class, 'store'])->name('store');
        Route::get('/{productCardDesign}/edit', [ProductCardDesignController::class, 'edit'])->name('edit');
        Route::put('/{productCardDesign}', [ProductCardDesignController::class, 'update'])->name('update');
        Route::get('/sample-products', [ProductCardDesignController::class, 'sampleProducts'])->name('sample-products');
        Route::post('/import', [ProductCardDesignController::class, 'import'])->name('import');
        Route::post('/{productCardDesign}/clone', [ProductCardDesignController::class, 'clone'])->name('clone');
        Route::post('/{productCardDesign}/default', [ProductCardDesignController::class, 'setDefault'])->name('default');
        Route::delete('/{productCardDesign}', [ProductCardDesignController::class, 'destroy'])->name('destroy');
    });

    // Offline Reasons
    Route::resource('offline-reasons', OfflineReasonController::class)->names('offline-reasons');

    // Cancellation Limits
    Route::get('/cancellation-limits', [CancellationLimitController::class, 'index'])->name('cancellation-limits');
    Route::put('/cancellation-limits', [CancellationLimitController::class, 'update'])->name('cancellation-limits.update');

    // Celebration Types
    Route::resource('celebration-types', CelebrationTypeController::class)->names('celebration-types');
    Route::get('/dining-bookings', [DiningBookingController::class, 'index'])->name('dining-bookings.index');
    Route::put('/dining-bookings/{booking}/status', [DiningBookingController::class, 'updateStatus'])->name('dining-bookings.update-status');

    // Refund Policies
    Route::prefix('refund-policies')->name('refund-policies.')->group(function () {
        Route::get('/', [RefundPolicyController::class, 'index'])->name('index');
        Route::get('/create', [RefundPolicyController::class, 'create'])->name('create');
        Route::post('/', [RefundPolicyController::class, 'store'])->name('store');
        Route::get('/{refundPolicy}/edit', [RefundPolicyController::class, 'edit'])->name('edit');
        Route::put('/{refundPolicy}', [RefundPolicyController::class, 'update'])->name('update');
        Route::delete('/{refundPolicy}', [RefundPolicyController::class, 'destroy'])->name('destroy');
        Route::patch('/{refundPolicy}/set-active', [RefundPolicyController::class, 'setActive'])->name('set-active');
    });

    // In web.php - add to admin group
    Route::prefix('support')->name('support.')->group(function () {
        Route::get('/', [SupportController::class, 'index'])->name('index');
        Route::get('/statistics', [SupportController::class, 'statistics'])->name('statistics');
        Route::get('/notification-summary', [SupportController::class, 'notificationSummary'])->name('notification-summary');
        Route::get('/export', [SupportController::class, 'export'])->name('export');
        Route::get('/{id}', [SupportController::class, 'show'])->name('show');
        Route::post('/{id}/reply', [SupportController::class, 'reply'])->name('reply');
        Route::put('/{id}/status', [SupportController::class, 'updateStatus'])->name('update-status');
        Route::post('/{id}/assign', [SupportController::class, 'assign'])->name('assign');
        Route::post('/bulk-update', [SupportController::class, 'bulkUpdate'])->name('bulk-update');
        Route::delete('/{id}', [SupportController::class, 'destroy'])->name('destroy');
    });

    Route::resource('support-questions', SupportQuestionController::class)
        ->except(['destroy'])
        ->names('support-questions');

    Route::patch('/faqs/{faq}/toggle-status', [FaqController::class, 'toggleStatus'])->name('faqs.toggle-status');
    Route::resource('faqs', FaqController::class)->except(['show'])->names('faqs');

    Route::get('/system-updates', [SystemUpdateController::class, 'index'])->name('system-updates.index');
    Route::post('/system-updates', [SystemUpdateController::class, 'store'])->name('system-updates.store');

    // General Settings
    Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
    Route::get('/settings/branding', [SettingController::class, 'branding'])->name('settings.branding');
    Route::get('/settings/invoice-template', [SettingController::class, 'invoiceTemplate'])->name('settings.invoice-template');
    Route::post('/settings/invoice-template', [SettingController::class, 'updateInvoiceTemplate'])->name('settings.invoice-template.update');
    Route::get('/settings/payment', [SettingController::class, 'payment'])->name('settings.payment');
    Route::get('/settings/cron', [SettingController::class, 'cron'])->name('settings.cron');
    Route::get('/settings/homepage', [SettingController::class, 'homepage'])->name('settings.homepage');
    Route::get('/settings/landing', [SettingController::class, 'homepage'])->name('settings.landing');
    Route::get('/settings/privacy', [SettingController::class, 'privacy'])->name('settings.privacy');
    Route::get('/settings/privacy/create', [SettingController::class, 'createLegalContent'])->name('settings.privacy.create');
    Route::post('/settings/privacy', [SettingController::class, 'storeLegalContent'])->name('settings.privacy.store');
    Route::get('/settings/privacy/{document}', [SettingController::class, 'showLegalContent'])->name('settings.privacy.show');
    Route::get('/settings/privacy/{document}/edit', [SettingController::class, 'editLegalContent'])->name('settings.privacy.edit');
    Route::put('/settings/privacy/{document}', [SettingController::class, 'updateLegalContent'])->name('settings.privacy.update');
    Route::delete('/settings/privacy/{document}', [SettingController::class, 'destroyLegalContent'])->name('settings.privacy.destroy');
    Route::get('/settings/driver-assignment', [SettingController::class, 'driverAssignment'])->name('settings.driver_assignment');
    Route::get('/settings/communication', [SettingController::class, 'communication'])->name('settings.communication');
    Route::get('/settings/notifications', [SettingController::class, 'notifications'])->name('settings.notifications');
    Route::get('/settings/assistant', [SettingController::class, 'assistant'])->name('settings.assistant');
    Route::get('/settings/assistant/error-logs', [SettingController::class, 'assistantErrorLogs'])->name('settings.assistant.error-logs');
    Route::post('/settings/assistant/test-gemini', [SettingController::class, 'testAssistantGemini'])->name('settings.assistant.test-gemini');
    Route::get('/settings/map', [SettingController::class, 'map'])->name('settings.map');
    Route::get('/settings/storage', [SettingController::class, 'storage'])->name('settings.storage');
    Route::get('/settings/parcel', [SettingController::class, 'parcel'])->name('settings.parcel');
    Route::get('/parcel-vehicle-types', [ParcelVehicleTypeController::class, 'index'])->name('parcel-vehicle-types.index');
    Route::post('/parcel-vehicle-types', [ParcelVehicleTypeController::class, 'store'])->name('parcel-vehicle-types.store');
    Route::put('/parcel-vehicle-types/{parcelVehicleType}', [ParcelVehicleTypeController::class, 'update'])->name('parcel-vehicle-types.update');
    Route::delete('/parcel-vehicle-types/{parcelVehicleType}', [ParcelVehicleTypeController::class, 'destroy'])->name('parcel-vehicle-types.destroy');
    Route::get('/settings/language', [SettingController::class, 'language'])->name('settings.language');
    Route::get('/settings/language/create', [SettingController::class, 'createLanguage'])->name('settings.language.create');
    Route::post('/settings', [SettingController::class, 'update'])->name('settings.update');
    Route::post('/settings/app-branding', [SettingController::class, 'updateAppBranding'])->name('settings.branding.post');
    Route::post('/settings/payment', [SettingController::class, 'updatePaymentSettings'])->name('settings.payment.post');
    Route::post('/settings/cron/install', [SettingController::class, 'installCron'])->name('settings.cron.install');
});



// ==================== RESTAURANT OWNER ROUTES ====================
require __DIR__.'/restaurant.php';

// ==================== PROFILE ROUTES ====================
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::fallback(function () {
    if (auth()->check()) {
        return redirect()->route(LoginDestination::routeName(auth()->user()));
    }

    return redirect()->route('login');
});
