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
use App\Http\Controllers\Api\Vendor\AvailabilityController as VendorAvailabilityController;
use App\Http\Controllers\Api\Vendor\EarningsController as VendorEarningsController;
use App\Http\Controllers\Api\Vendor\OverviewController as VendorOverviewController;
use App\Http\Controllers\Api\Vendor\ProfileController as VendorProfileController;
use App\Http\Controllers\Api\Vendor\ProfileImageController as VendorProfileImageController;
use App\Http\Controllers\Api\Vendor\ServiceController as VendorServiceController;
use App\Http\Controllers\Api\Vendor\ServiceImageController as VendorServiceImageController;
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
    Route::get('availability/month', [ServiceController::class, 'availabilityCombined']); // checkout calendar for the bag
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
    Route::post('register-provider', [CustomerAuthController::class, 'registerProvider'])->middleware('throttle:customer-auth');
    Route::post('login', [CustomerAuthController::class, 'login'])->middleware('throttle:customer-auth');
    Route::post('forgot-password', [CustomerAuthController::class, 'forgotPassword'])->middleware('throttle:customer-auth');
    Route::post('reset-password', [CustomerAuthController::class, 'resetPassword'])->middleware('throttle:customer-auth');
    Route::post('logout', [CustomerAuthController::class, 'logout'])->middleware('auth:sanctum');
    Route::get('me', [CustomerAuthController::class, 'me'])->middleware(['auth:sanctum', 'customer_or_vendor']);
});

// Provider dashboard (2026-12-08): approved, active providers only; every query is scoped to the signed-in provider.
Route::middleware(['auth:sanctum', 'vendor', 'throttle:public-api'])->prefix('vendor')->group(function () {
    Route::get('overview', VendorOverviewController::class);

    Route::get('bookings', [VendorBookingController::class, 'index']);
    Route::get('bookings/{id}', [VendorBookingController::class, 'show'])->whereNumber('id');
    Route::patch('bookings/{id}/status', [VendorBookingController::class, 'updateStatus'])->whereNumber('id');
    Route::post('bookings/{id}/cancel', [VendorBookingController::class, 'cancel'])->whereNumber('id');

    Route::get('services', [VendorServiceController::class, 'index']);
    Route::post('services', [VendorServiceController::class, 'store']);
    Route::get('services/{id}', [VendorServiceController::class, 'show'])->whereNumber('id');
    Route::patch('services/{id}', [VendorServiceController::class, 'update'])->whereNumber('id');
    Route::patch('services/{id}/availability', [VendorAvailabilityController::class, 'updateService'])->whereNumber('id');
    Route::post('services/{id}/images', [VendorServiceImageController::class, 'store'])->whereNumber('id');
    // A photo is named by its stored path in the request body ({ path }).
    Route::post('services/{id}/images/replace', [VendorServiceImageController::class, 'replace'])->whereNumber('id');
    Route::patch('services/{id}/images/primary', [VendorServiceImageController::class, 'primary'])->whereNumber('id');
    Route::delete('services/{id}/images', [VendorServiceImageController::class, 'destroy'])->whereNumber('id');

    Route::get('availability', [VendorAvailabilityController::class, 'index']);
    Route::patch('availability/limits', [VendorAvailabilityController::class, 'updateLimits']);
    Route::post('availability/blocks', [VendorAvailabilityController::class, 'storeBlock']);
    Route::delete('availability/blocks/{id}', [VendorAvailabilityController::class, 'destroyBlock'])->whereNumber('id');

    Route::get('earnings', VendorEarningsController::class);

    Route::get('profile', [VendorProfileController::class, 'show']);
    Route::patch('profile', [VendorProfileController::class, 'update']);
    Route::post('profile/logo', [VendorProfileImageController::class, 'storeLogo']);
    Route::delete('profile/logo', [VendorProfileImageController::class, 'destroyLogo']);
    Route::post('profile/portfolio', [VendorProfileImageController::class, 'storePortfolio']);
    Route::post('profile/portfolio/{index}/replace', [VendorProfileImageController::class, 'replacePortfolio'])->whereNumber('index');
    Route::delete('profile/portfolio/{index}', [VendorProfileImageController::class, 'destroyPortfolio'])->whereNumber('index');

    // The provider's personal profile (their own account, not the business).
    Route::put('me/profile', [CustomerAuthController::class, 'updateProfile']);
    Route::put('me/password', [CustomerAuthController::class, 'updatePassword']);
    Route::post('me/avatar', [CustomerAuthController::class, 'updateAvatar']);
    Route::delete('me/avatar', [CustomerAuthController::class, 'destroyAvatar']);
});

Route::middleware(['auth:sanctum', 'customer', 'throttle:public-api'])->group(function () {
    Route::put('me/profile', [CustomerAuthController::class, 'updateProfile']);
    Route::put('me/password', [CustomerAuthController::class, 'updatePassword']);
    Route::post('me/avatar', [CustomerAuthController::class, 'updateAvatar']);
    Route::delete('me/avatar', [CustomerAuthController::class, 'destroyAvatar']);

    Route::get('cart', [CartController::class, 'index']);
    Route::post('cart', [CartController::class, 'store']);
    Route::post('cart/packages', [CartController::class, 'storePackage'])->name('cart.packages.store');
    Route::patch('cart/{id}', [CartController::class, 'update']);
    Route::delete('cart/{id}', [CartController::class, 'destroy']);

    Route::post('checkout', [CheckoutController::class, 'store']);
    Route::post('checkout/preview', [CheckoutController::class, 'preview']);
    Route::get('checkout/{group}', [CheckoutController::class, 'show'])->whereUuid('group');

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
        Route::get('categories/{id}', [CategoryController::class, 'show'])->whereNumber('id');
        Route::post('categories', [CategoryController::class, 'store']);
        Route::put('categories/{id}', [CategoryController::class, 'update']);
        Route::patch('categories/{id}/status', [CategoryController::class, 'updateStatus']);

        Route::get('event-types', [EventTypeController::class, 'index']);
        Route::get('event-types/{id}', [EventTypeController::class, 'show'])->whereNumber('id');
        Route::post('event-types', [EventTypeController::class, 'store']);
        Route::post('event-types/{id}/image', [EventTypeController::class, 'storeImage'])->whereNumber('id');
        Route::delete('event-types/{id}/image', [EventTypeController::class, 'destroyImage'])->whereNumber('id');
        Route::put('event-types/{id}', [EventTypeController::class, 'update']);
        Route::patch('event-types/{id}/status', [EventTypeController::class, 'updateStatus']);

        // 4b. Services (read-only monitoring; providers manage their own services)
        Route::get('services', [AdminServiceController::class, 'index']);
        Route::get('services/{id}', [AdminServiceController::class, 'show'])->whereNumber('id');

        // 5. Orders (read-only monitoring)
        Route::get('orders', [OrderController::class, 'index']);
        Route::get('orders/{order}', [OrderController::class, 'show']);

        // 6. Finance
        Route::get('transactions', [TransactionController::class, 'index']);
        Route::get('transactions/{transaction}', [TransactionController::class, 'show'])->whereNumber('transaction');
        Route::patch('transactions/{transaction}/payout', [TransactionController::class, 'recordPayout']);
        Route::post('transactions/{transaction}/pay-out', [TransactionController::class, 'payOutEarning'])->whereNumber('transaction');

        // 7. Reviews (hide = soft delete, restore = un-hide)
        Route::get('reviews', [ReviewController::class, 'index']);
        Route::get('reviews/{id}', [ReviewController::class, 'show'])->whereNumber('id');
        Route::delete('reviews/{review}', [ReviewController::class, 'destroy']);
        Route::patch('reviews/{review}/restore', [ReviewController::class, 'restore'])->withTrashed();

        // 8. Admin profile
        Route::put('profile', [ProfileController::class, 'update']);
        Route::put('profile/password', [ProfileController::class, 'updatePassword']);
    });
});
