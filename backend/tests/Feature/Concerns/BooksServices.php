<?php

namespace Tests\Feature\Concerns;

use App\Models\Category;
use App\Models\Order;
use App\Models\Package;
use App\Models\PackageItem;
use App\Models\Service;
use App\Models\ServiceRule;
use App\Models\User;
use App\Services\Payments\StripeGateway;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Tests\Fakes\FakeStripeGateway;

/**
 * Shared set-up for booking tests: a provider with two services, a fake Stripe,
 * and helpers to book and pay through the real API.
 * "Today" is frozen at Saturday 2027-01-02 10:00 (Amman time).
 */
trait BooksServices
{
    protected FakeStripeGateway $stripe;
    protected User $vendor;
    protected Category $category;

    protected function setUpBooking(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-02 10:00', 'Asia/Amman'));
        config([
            'fiesta.commission_rate' => 10,
            'services.stripe.webhook_secret' => 'whsec_test_secret',
            'fiesta.frontend_url' => 'http://localhost:5173',
        ]);

        $this->stripe = new FakeStripeGateway;
        $this->app->instance(StripeGateway::class, $this->stripe);

        $this->category = new Category(['name' => 'Sweets', 'slug' => 'sweets']);
        $this->category->is_active = true;
        $this->category->save();

        $this->vendor = $this->makeUser('vendor', [
            'business_name' => 'Maison Lulu',
            'delivery_zones' => [['area' => 'Abdoun', 'area_ar' => 'عبدون', 'fee' => 3]],
        ]);
    }

    protected function tearDownBooking(): void
    {
        CarbonImmutable::setTestNow();
    }

    protected function makeUser(string $role, array $attributes = []): User
    {
        $user = new User(array_merge(['name' => 'Lina Haddad', 'email' => $role.Str::random(6).'@example.test', 'password' => 'Secret123'], $attributes));
        $user->forceFill(['role' => $role, 'is_active' => true, 'vendor_approval_status' => $role === 'vendor' ? 'approved' : null])->save();

        return $user;
    }

    /**
     * A fixed-price service with no service limits. By default it is open Saturday and Sunday
     * 16:00–20:00 with room for 5 bookings per slot; pass $slots to choose other times.
     */
    protected function makeService(?User $vendor = null, string $name = 'Celebration Cake', float $price = 50, ?array $slots = null): Service
    {
        $service = new Service([
            'vendor_id' => ($vendor ?? $this->vendor)->id, 'category_id' => $this->category->id,
            'name' => $name, 'price' => $price, 'pricing_method' => 'fixed', 'pricing_unit' => 'per cake',
        ]);
        $service->is_active = true;
        $service->save();

        ServiceRule::create([
            'service_id' => $service->id, 'min_quantity' => 1, 'max_quantity' => 5, 'advance_notice_days' => 1,
            'daily_limit' => null, 'weekly_limit' => null,
            'weekly_slots' => $slots ?? [
                ['day' => 'sat', 'start' => '16:00', 'end' => '20:00', 'capacity' => 5],
                ['day' => 'sun', 'start' => '16:00', 'end' => '20:00', 'capacity' => 5],
            ],
        ]);

        return $service;
    }

    /**
     * A curated package. $items: [[Service, quantity, package unit price, provider share %], ...].
     * The original price is the service's real price, as in production.
     */
    protected function makePackage(array $items, string $name = 'Birthday Bliss'): Package
    {
        $package = new Package(['type' => Package::TYPE_FIESTA, 'name' => $name, 'guest_count' => 25, 'price' => 0]);
        $package->forceFill(['is_active' => true])->save();

        $total = 0;
        foreach ($items as [$service, $quantity, $agreed, $share]) {
            PackageItem::create([
                'package_id' => $package->id, 'service_id' => $service->id, 'quantity' => $quantity,
                'original_price' => $service->price, 'agreed_price' => $agreed, 'provider_discount_share' => $share,
            ]);
            $total += $agreed * $quantity;
        }
        $package->forceFill(['price' => $total])->save();

        return $package;
    }

    protected function packageChoices(array $overrides = []): array
    {
        return array_merge([
            'event_date' => '2027-01-09', // Saturday
            'event_time' => '18:00',
            'delivery_area' => 'Abdoun',
            'event_address' => 'Abdoun, Street 5, Building 12',
        ], $overrides);
    }

    protected function bookingLine(Service $service, string $date = '2027-01-09'): array
    {
        return [
            'service_id' => $service->id,
            'event_date' => $date,
            'start_time' => '16:00',
            'quantity' => 1,
            'delivery_area' => 'Abdoun',
            'event_address' => 'Abdoun, Street 5, Building 12',
        ];
    }

    /** Bag → checkout (opens a Stripe page). Returns the checkout group. */
    protected function checkoutService(User $customer, Service $service, string $date = '2027-01-09'): string
    {
        $this->actingAs($customer)->postJson('/api/cart', $this->bookingLine($service, $date))->assertCreated();

        return $this->actingAs($customer)->postJson('/api/checkout', ['location' => ['lat' => 31.95, 'lng' => 35.91]])->assertCreated()->json('data.checkout_group');
    }

    /** The customer pays on Stripe and the signed webhook arrives. */
    protected function payLatestSession(): void
    {
        $this->sendWebhook('checkout.session.completed', $this->stripe->markPaid(array_key_last($this->stripe->sessions)))->assertNoContent();
    }

    /** Books and pays in one go; returns the confirmed booking. */
    protected function bookAndPay(User $customer, Service $service, string $date = '2027-01-09'): Order
    {
        $group = $this->checkoutService($customer, $service, $date);
        $this->payLatestSession();

        return Order::where('checkout_group', $group)->sole();
    }

    protected function sendWebhook(string $type, array $session)
    {
        $payload = json_encode(['id' => 'evt_'.Str::random(8), 'object' => 'event', 'type' => $type, 'data' => ['object' => $session]]);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test_secret');

        return $this->call('POST', '/api/stripe/webhook', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            'CONTENT_TYPE' => 'application/json',
        ], $payload);
    }
}
