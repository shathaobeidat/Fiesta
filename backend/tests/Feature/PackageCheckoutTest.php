<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BooksServices;
use Tests\TestCase;

/**
 * Paying for a package: one Stripe page, one independent booking per service,
 * discount shared between provider and Fiesta, commission per the approved formula.
 * Commission rate in tests: 10%.
 */
class PackageCheckoutTest extends TestCase
{
    use BooksServices;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBooking();
    }

    protected function tearDown(): void
    {
        $this->tearDownBooking();
        parent::tearDown();
    }

    public function test_package_becomes_one_booking_per_service_with_shared_discount(): void
    {
        $customer = $this->makeUser('customer');
        $cake = $this->makeService(name: 'Cake', price: 50);
        $box = $this->makeService(name: 'Box', price: 20);
        $package = $this->makePackage([[$cake, 2, 45, 50], [$box, 1, 18, 50]]);

        $this->actingAs($customer)->postJson('/api/cart/packages', $this->packageChoices(['package_id' => $package->id]))->assertCreated();
        $group = $this->actingAs($customer)->postJson('/api/checkout', ['location' => ['lat' => 31.95, 'lng' => 35.91]])->assertCreated()->json('data.checkout_group');
        $this->assertCount(2, $this->stripe->created[0]['params']['line_items']); // one Stripe page, one line per service

        // Until the payment succeeds the package stays in the bag and no booking exists.
        $this->assertSame(0, Order::count());
        $this->actingAs($customer)->getJson('/api/cart')->assertJsonCount(1, 'data');
        $this->payLatestSession();

        $orders = Order::with('item')->where('checkout_group', $group)->orderBy('id')->get();
        $this->assertCount(2, $orders);
        [$cakeOrder, $boxOrder] = $orders;

        // Cake: 100 original, 10 discount (provider 5), commission 10% × 100 − Fiesta's 5 = 5, delivery 3.
        $this->assertSame($package->id, $cakeOrder->item->package_id);
        $this->assertSame('100.000', $cakeOrder->subtotal);
        $this->assertSame('10.000', $cakeOrder->discount_amount);
        $this->assertSame('5.000', $cakeOrder->provider_discount_amount);
        $this->assertSame('5.000', $cakeOrder->commission_amount);
        $this->assertSame('3.000', $cakeOrder->delivery_fee);
        $this->assertSame('93.000', $cakeOrder->total_amount);
        $this->assertSame(2, $cakeOrder->item->quantity);

        // Box: same provider, so no second delivery fee. 20 original, 2 discount (provider 1), commission 2 − 1 = 1.
        $this->assertSame('0.000', $boxOrder->delivery_fee);
        $this->assertSame('1.000', $boxOrder->commission_amount);
        $this->assertSame('18.000', $boxOrder->total_amount);

        // After payment the bag is empty and both bookings are confirmed and show the package.
        $this->actingAs($customer)->getJson('/api/cart')->assertJsonCount(0, 'data');

        $this->assertSame(['active', 'active'], Order::where('checkout_group', $group)->orderBy('id')->pluck('status')->all());
        $this->actingAs($customer)->getJson("/api/me/bookings/{$cakeOrder->id}")
            ->assertOk()
            ->assertJsonPath('data.package.name', 'Birthday Bliss')
            ->assertJsonPath('data.price.original_amount', '100.000')
            ->assertJsonPath('data.price.discount', '10.000');

        // Provider earning = what the customer paid − Fiesta's commission (93 − 5 = 88, includes delivery).
        $this->assertSame('88.000', $cakeOrder->transactions()->where('type', 'vendor_earning')->value('amount'));
    }

    public function test_a_service_and_a_package_are_paid_on_the_same_stripe_page(): void
    {
        $customer = $this->makeUser('customer');
        $package = $this->makePackage([[$this->makeService(name: 'Cake'), 1, 45, 50]]);
        $single = $this->makeService(name: 'Single');

        $this->actingAs($customer)->postJson('/api/cart', $this->bookingLine($single))->assertCreated();
        $this->actingAs($customer)->postJson('/api/cart/packages', $this->packageChoices(['package_id' => $package->id]))->assertCreated();

        $group = $this->actingAs($customer)->postJson('/api/checkout', ['location' => ['lat' => 31.95, 'lng' => 35.91]])->assertCreated()->json('data.checkout_group');
        $this->assertCount(1, $this->stripe->created);
        $this->payLatestSession();

        $this->assertSame(2, Order::where('checkout_group', $group)->count());
        $this->actingAs($customer)->getJson('/api/cart')->assertJsonCount(0, 'data');
    }

    public function test_only_the_taken_service_is_refunded_if_it_fills_up_before_payment(): void
    {
        $customer = $this->makeUser('customer');
        $cake = $this->makeService(name: 'Cake');
        $photos = $this->makeService(name: 'Photos', price: 100, dailyLimit: 1);
        $package = $this->makePackage([[$cake, 1, 45, 50], [$photos, 1, 90, 50]]);

        $this->actingAs($customer)->postJson('/api/cart/packages', $this->packageChoices(['package_id' => $package->id]))->assertCreated();
        $group = $this->actingAs($customer)->postJson('/api/checkout', ['location' => ['lat' => 31.95, 'lng' => 35.91]])->assertCreated()->json('data.checkout_group');

        // Someone else books and pays the last photo slot first.
        $this->bookAndPay($this->makeUser('customer'), $photos);

        $this->sendWebhook('checkout.session.completed', $this->stripe->markPaid('cs_test_1'))->assertNoContent();

        $orders = Order::with('item')->where('checkout_group', $group)->orderBy('id')->get();
        $this->assertSame('active', $orders[0]->status);
        $this->assertSame('cancelled', $orders[1]->status);
        $this->assertSame('refunded', $orders[1]->payment_status);
        $this->assertSame([['payment_intent' => 'pi_test_cs_test_1', 'amount' => 90000]], $this->stripe->refunds);
    }
}
