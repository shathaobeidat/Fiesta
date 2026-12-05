<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Services\Booking\CancellationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BooksServices;
use Tests\TestCase;

/**
 * Provider-wide limits (max_daily_bookings / max_weekly_bookings) count every
 * booked service of the provider. Week = Saturday → Friday.
 * 2027-01-09 is a Saturday, 2027-01-10 a Sunday (same week), 2027-01-16 the next Saturday.
 */
class VendorLimitsTest extends TestCase
{
    use BooksServices;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBooking();
        $this->vendor->forceFill(['max_daily_bookings' => 2, 'max_weekly_bookings' => 3])->save();
    }

    protected function tearDown(): void
    {
        $this->tearDownBooking();
        parent::tearDown();
    }

    public function test_daily_limit_counts_all_services_of_the_provider(): void
    {
        $cake = $this->makeService(name: 'Cake');
        $box = $this->makeService(name: 'Dessert Box');

        $this->bookAndPay($this->makeUser('customer'), $cake);
        $this->bookAndPay($this->makeUser('customer'), $box);

        // Each service still has room (capacity 5), but the provider reached 2 bookings that day.
        $this->getJson("/api/services/{$cake->id}/availability?date=2027-01-09")
            ->assertOk()
            ->assertJsonPath('data.bookable', false)
            ->assertJsonPath('data.reason', 'vendor_daily_limit_reached');

        $this->actingAs($this->makeUser('customer'))->postJson('/api/cart', $this->bookingLine($box))
            ->assertUnprocessable();

        // Another provider is not affected.
        $other = $this->makeService($this->makeUser('vendor', ['delivery_zones' => [['area' => 'Abdoun', 'area_ar' => 'عبدون', 'fee' => 3]]]), 'Other Cake');
        $this->getJson("/api/services/{$other->id}/availability?date=2027-01-09")->assertJsonPath('data.bookable', true);
    }

    public function test_weekly_limit_runs_saturday_to_friday(): void
    {
        $cake = $this->makeService();

        $this->bookAndPay($this->makeUser('customer'), $cake, '2027-01-09');
        $this->bookAndPay($this->makeUser('customer'), $cake, '2027-01-09');
        $this->bookAndPay($this->makeUser('customer'), $cake, '2027-01-10');

        $this->getJson("/api/services/{$cake->id}/availability?date=2027-01-10")
            ->assertJsonPath('data.reason', 'vendor_weekly_limit_reached')
            ->assertJsonPath('data.vendor_weekly_remaining', 0);

        // The next week starts again from zero.
        $this->getJson("/api/services/{$cake->id}/availability?date=2027-01-16")
            ->assertJsonPath('data.bookable', true)
            ->assertJsonPath('data.vendor_weekly_remaining', 3);
    }

    public function test_unpaid_and_cancelled_bookings_do_not_count(): void
    {
        $cake = $this->makeService();

        $this->checkoutService($this->makeUser('customer'), $cake); // opened Stripe but never paid
        $paid = $this->bookAndPay($this->makeUser('customer'), $cake);
        $this->bookAndPay($this->makeUser('customer'), $cake);

        $this->getJson("/api/services/{$cake->id}/availability?date=2027-01-09")->assertJsonPath('data.reason', 'vendor_daily_limit_reached');

        app(CancellationService::class)->cancel($paid, $this->vendor, 'Oven broke down.');

        $this->getJson("/api/services/{$cake->id}/availability?date=2027-01-09")
            ->assertJsonPath('data.bookable', true)
            ->assertJsonPath('data.vendor_daily_remaining', 1);
    }

    public function test_payment_that_arrives_after_the_limit_is_full_is_refunded(): void
    {
        $this->vendor->forceFill(['max_daily_bookings' => 1])->save();
        $cake = $this->makeService(name: 'Cake');
        $box = $this->makeService(name: 'Dessert Box');

        // Both customers open a payment page while one place is still free.
        $first = $this->checkoutService($this->makeUser('customer'), $cake);
        $second = $this->checkoutService($this->makeUser('customer'), $box);

        $this->sendWebhook('checkout.session.completed', $this->stripe->markPaid('cs_test_1'))->assertNoContent();
        $this->sendWebhook('checkout.session.completed', $this->stripe->markPaid('cs_test_2'))->assertNoContent();

        $this->assertSame('confirmed', Order::where('checkout_group', $first)->sole()->status);

        $late = Order::where('checkout_group', $second)->sole();
        $this->assertSame('expired', $late->status);
        $this->assertSame('refunded', $late->payment_status);
        $this->assertCount(1, $this->stripe->refunds);
    }
}
