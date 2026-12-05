<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Services\Booking\CancellationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Concerns\BooksServices;
use Tests\TestCase;

/** The provider cancels a paid booking: the customer always gets a full refund. */
class CancellationTest extends TestCase
{
    use BooksServices;
    use RefreshDatabase;

    private CancellationService $cancellations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBooking();
        $this->cancellations = app(CancellationService::class);
    }

    protected function tearDown(): void
    {
        $this->tearDownBooking();
        parent::tearDown();
    }

    public function test_provider_cancels_with_a_full_refund_and_earnings_are_voided(): void
    {
        $customer = $this->makeUser('customer');
        $order = $this->bookAndPay($customer, $this->makeService());
        $paidFils = (int) round($order->total_amount * 1000);

        $order = $this->cancellations->cancel($order, $this->vendor, 'The oven broke down.');

        $this->assertSame(Order::STATUS_CANCELLED, $order->status);
        $this->assertSame('refunded', $order->payment_status);
        $this->assertSame($this->vendor->id, $order->cancelled_by);
        $this->assertNotNull($order->cancelled_at);
        $this->assertSame([['payment_intent' => 'pi_test_cs_test_1', 'amount' => $paidFils]], $this->stripe->refunds);

        $this->assertSame('paid', $order->transactions()->where('type', 'refund')->sole()->status);
        $this->assertSame(0, $order->transactions()
            ->whereIn('type', ['platform_commission', 'vendor_earning'])
            ->where('status', '!=', 'failed')->count());

        // The customer sees why and that the money is back.
        $this->actingAs($customer)->getJson("/api/me/bookings/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancellation.reason', 'The oven broke down.')
            ->assertJsonPath('data.refund.status', 'refunded');
    }

    public function test_only_the_bookings_provider_can_cancel(): void
    {
        $order = $this->bookAndPay($this->makeUser('customer'), $this->makeService());

        foreach ([$this->makeUser('vendor'), $order->customer] as $intruder) {
            try {
                $this->cancellations->cancel($order, $intruder, 'No reason');
                $this->fail('Cancellation should have been refused.');
            } catch (AuthorizationException) {
                // expected
            }
        }

        $this->assertSame('confirmed', $order->fresh()->status);
        $this->assertSame([], $this->stripe->refunds);
    }

    public function test_unpaid_started_or_completed_bookings_cannot_be_cancelled(): void
    {
        $service = $this->makeService();

        $unpaid = Order::where('checkout_group', $this->checkoutService($this->makeUser('customer'), $service))->sole();
        $started = $this->bookAndPay($this->makeUser('customer'), $service);
        $started->forceFill(['status' => Order::STATUS_IN_PROGRESS])->save();
        $completed = $this->bookAndPay($this->makeUser('customer'), $service);
        $completed->forceFill(['status' => Order::STATUS_COMPLETED])->save();

        foreach ([$unpaid, $started, $completed] as $order) {
            try {
                $this->cancellations->cancel($order, $this->vendor, 'Busy');
                $this->fail("Booking in status {$order->status} should not be cancellable.");
            } catch (ValidationException) {
                // expected
            }
        }

        $this->assertSame(0, Order::where('status', 'cancelled')->count());
    }

    public function test_a_reason_is_required(): void
    {
        $order = $this->bookAndPay($this->makeUser('customer'), $this->makeService());

        $this->expectException(ValidationException::class);
        $this->cancellations->cancel($order, $this->vendor, '   ');
    }

    public function test_refused_refund_stays_pending_and_can_be_retried(): void
    {
        $order = $this->bookAndPay($this->makeUser('customer'), $this->makeService());

        $this->stripe->failRefunds = true;
        $order = $this->cancellations->cancel($order, $this->vendor, 'Provider closed.');

        // Cancelled, but the money has not gone back yet.
        $this->assertSame(Order::STATUS_CANCELLED, $order->status);
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('pending', $order->transactions()->where('type', 'refund')->sole()->status);

        $this->stripe->failRefunds = false;
        $order = $this->cancellations->retryRefund($order);

        $this->assertSame('refunded', $order->payment_status);
        $this->assertSame('paid', $order->transactions()->where('type', 'refund')->sole()->status);
        $this->assertCount(1, $this->stripe->refunds);

        // Nothing left to retry.
        $this->expectException(ValidationException::class);
        $this->cancellations->retryRefund($order);
    }
}
