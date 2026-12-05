<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\ServiceController as AdminServiceController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EventTypeController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\ReviewController;
use App\Http\Controllers\Admin\TransactionController;
use App\Http\Controllers\Admin\VendorController;
use App\Http\Controllers\Api\AuthController as CustomerAuthController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\VendorBookingController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\FavoriteController;
use App\Http\Controllers\Api\PackageController;
use App\Http\Controllers\Api\PlannerController;
use App\Http\Controllers\Api\ProviderController;
use App\Http\Controllers\Api\ReviewController as CustomerReviewController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\StripeWebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Fiesta Customer Catalog API  (public, prefix: /api)
|--------------------------------------------------------------------------
| No login needed. Only bookable services and fully bookable packages are visible.
| Prices, availability and totals are always calculated here, never by the browser.
*/

Route::middleware('throttle:public-api')->group(function () {
    Route::get('categories', [CatalogController::class, 'categories']);
    Route::get('event-types', [CatalogController::class, 'eventTypes']);
    Route::get('reviews/latest', [CatalogController::class, 'latestReviews']);

    Route::get('services', [ServiceController::class, 'index']);
    Route::get('services/{id}', [ServiceController::class, 'show']);
    Route::get('services/{id}/availability', [ServiceController::class, 'availability']);
    Route::get('services/{id}/availability/month', [ServiceController::class, 'availabilityMonth']);
    Route::post('services/{id}/quote', [ServiceController::class, 'quote']);

    Route::get('packages', [PackageController::class, 'index']);
    Route::get('packages/{id}', [PackageController::class, 'show']);
    // Preview before adding a package to the bag: each service's time, prices and total.
    Route::post('packages/{id}/schedule', [PackageController::class, 'schedule']);

    // Provider public profile (AI Planner, service pages).
    Route::get('providers/{id}', [ProviderController::class, 'show'])->whereNumber('id');
    Route::get('planner/options', [PlannerController::class, 'options']);
});

/*
|--------------------------------------------------------------------------
| Customer account, bag, checkout and bookings
|--------------------------------------------------------------------------
| Sanctum SPA auth: GET /sanctum/csrf-cookie first, then a session cookie.
*/

Route::prefix('auth')->group(function () {
    Route::post('register', [CustomerAuthController::class, 'register'])->middleware('throttle:customer-auth');
    Route::post('login', [CustomerAuthController::class, 'login'])->middleware('throttle:customer-auth');
    Route::post('forgot-password', [CustomerAuthController::class, 'forgotPassword'])->middleware('throttle:customer-auth');
    Route::post('reset-password', [CustomerAuthController::class, 'resetPassword'])->middleware('throttle:customer-auth');
    Route::post('logout', [CustomerAuthController::class, 'logout'])->middleware('auth:sanctum');
    Route::get('me', [CustomerAuthController::class, 'me'])->middleware(['auth:sanctum', 'customer_or_vendor']);
});

// Vendor dashboard (minimal version, 2026-12-05): the provider's paid bookings.
Route::middleware(['auth:sanctum', 'vendor', 'throttle:public-api'])->prefix('vendor')->group(function () {
    Route::get('bookings', [VendorBookingController::class, 'index']);
    Route::patch('bookings/{id}/status', [VendorBookingController::class, 'updateStatus'])->whereNumber('id');
    Route::post('bookings/{id}/cancel', [VendorBookingController::class, 'cancel'])->whereNumber('id');
});

Route::middleware(['auth:sanctum', 'customer', 'throttle:public-api'])->group(function () {
    Route::put('me/profile', [CustomerAuthController::class, 'updateProfile']);
    Route::put('me/password', [CustomerAuthController::class, 'updatePassword']);

    Route::get('cart', [CartController::class, 'index']);
    Route::post('cart', [CartController::class, 'store']);
    Route::post('cart/packages', [CartController::class, 'storePackage'])->name('cart.packages.store');
    Route::patch('cart/{id}', [CartController::class, 'update']);
    Route::delete('cart/{id}', [CartController::class, 'destroy']);

    Route::post('checkout', [CheckoutController::class, 'store']);
    Route::post('checkout/preview', [CheckoutController::class, 'preview']);
    Route::get('checkout/{group}', [CheckoutController::class, 'show'])->whereUuid('group');
    Route::post('checkout/{group}/pay', [CheckoutController::class, 'payAgain'])->whereUuid('group');

    Route::get('me/favorites', [FavoriteController::class, 'index']);
    Route::post('me/favorites/toggle', [FavoriteController::class, 'toggle']);

    Route::get('me/bookings', [BookingController::class, 'index']);
    Route::get('me/bookings/{id}', [BookingController::class, 'show']);

    // Reviews: only after a booking is completed (one per booking).
    Route::get('me/services/{id}/review', [CustomerReviewController::class, 'eligibility'])->whereNumber('id');
    Route::post('me/bookings/{id}/review', [CustomerReviewController::class, 'store'])->whereNumber('id');

    // AI Planner. Every request is validated and priced by the backend; the AI never sets a price.
    Route::post('planner/services', [PlannerController::class, 'services']);
    Route::post('planner/quote', [PlannerController::class, 'quote']);
    Route::post('planner/cart', [PlannerController::class, 'addToCart']);
});

// AI Planner requests that call the AI (paid): customers only, with an hourly limit.
Route::middleware(['auth:sanctum', 'customer', 'throttle:planner-ai'])->group(function () {
    Route::post('planner/analyze', [PlannerController::class, 'analyze']);
    Route::post('planner/generate', [PlannerController::class, 'generate']);
});

// Called by Stripe (verified by signature, no session).
Route::post('stripe/webhook', StripeWebhookController::class);

/*
|--------------------------------------------------------------------------
| Fiesta Admin API  (prefix: /api/admin)
|--------------------------------------------------------------------------
| Authentication: Laravel Sanctum, first-party session cookie + CSRF.
| 1. The page calls GET /sanctum/csrf-cookie
| 2. POST /api/admin/login starts the session
| 3. Every other route requires auth:sanctum AND the admin middleware.
*/

Route::prefix('admin')->group(function () {

    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:admin-login');

    Route::middleware(['auth:sanctum', 'admin', 'throttle:admin-api'])->group(function () {

        // Session
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);

        // 1. Dashboard
        Route::get('dashboard', [DashboardController::class, 'index']);

        // 2. Customer accounts
        Route::get('customers', [CustomerController::class, 'index']);
        Route::get('customers/{user}', [CustomerController::class, 'show']);
        Route::patch('customers/{user}/status', [CustomerController::class, 'updateStatus']);

        // 3. Vendor management
        Route::get('vendors', [VendorController::class, 'index']);
        Route::get('vendors/options', [VendorController::class, 'options']);
        Route::get('vendors/{user}', [VendorController::class, 'show']);
        Route::patch('vendors/{user}/approval', [VendorController::class, 'updateApproval']);
        Route::patch('vendors/{user}/status', [VendorController::class, 'updateStatus']);

        // 4. Categories and event types (no hard delete: deactivate instead)
        Route::get('categories', [CategoryController::class, 'index']);
        Route::post('categories', [CategoryController::class, 'store']);
        Route::put('categories/{id}', [CategoryController::class, 'update']);
        Route::patch('categories/{id}/status', [CategoryController::class, 'updateStatus']);

        Route::get('event-types', [EventTypeController::class, 'index']);
        Route::post('event-types', [EventTypeController::class, 'store']);
        Route::put('event-types/{id}', [EventTypeController::class, 'update']);
        Route::patch('event-types/{id}/status', [EventTypeController::class, 'updateStatus']);

        // 4b. Services (read-only monitoring; providers manage their own services)
        Route::get('services', [AdminServiceController::class, 'index']);

        // 5. Orders (read-only monitoring)
        Route::get('orders', [OrderController::class, 'index']);
        Route::get('orders/{order}', [OrderController::class, 'show']);

        // 6. Finance
        Route::get('transactions', [TransactionController::class, 'index']);
        Route::patch('transactions/{transaction}/payout', [TransactionController::class, 'recordPayout']);

        // 7. Reviews (hide = soft delete, restore = un-hide)
        Route::get('reviews', [ReviewController::class, 'index']);
        Route::delete('reviews/{review}', [ReviewController::class, 'destroy']);
        Route::patch('reviews/{review}/restore', [ReviewController::class, 'restore'])->withTrashed();

        // 8. Admin profile
        Route::put('profile', [ProfileController::class, 'update']);
        Route::put('profile/password', [ProfileController::class, 'updatePassword']);
    });
});
