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

    // ---- One-click packages (2026-12-11): date, time and area come from Checkout ----------------

    public function test_a_package_is_added_in_one_click_and_shows_its_prices_until_checkout(): void
    {
        $customer = $this->makeUser('customer');
        $package = $this->makePackage([[$this->makeService(name: 'Cake', price: 50), 2, 45, 50], [$this->makeService(name: 'Box', price: 20), 1, 18, 50]]);

        $this->actingAs($customer)->postJson('/api/cart/packages', ['package_id' => $package->id])->assertCreated()
            ->assertJsonPath('meta.cart_count', 1)->assertJsonPath('meta.merged', false)
            ->assertJsonPath('data.event_date', null)
            ->assertJsonPath('data.available', true)
            ->assertJsonPath('data.totals.package_price', '108.000') // 2 × 45 + 18
            ->assertJsonPath('data.totals.delivery_fees', '0.000')   // added at Checkout, with the area
            ->assertJsonPath('data.services.0.start_time', null);

        // The same package again is not a second line.
        $this->actingAs($customer)->postJson('/api/cart/packages', ['package_id' => $package->id])->assertOk()
            ->assertJsonPath('meta.merged', true)->assertJsonPath('meta.cart_count', 1);

        // Half an event is refused; a full one is still accepted (older behaviour).
        $this->actingAs($customer)->postJson('/api/cart/packages', ['package_id' => $package->id, 'event_date' => '2027-01-09'])
            ->assertUnprocessable()->assertJsonValidationErrors(['event_time', 'delivery_area']);
    }

    public function test_an_undated_package_takes_the_checkout_event_with_the_bags_services(): void
    {
        $customer = $this->makeUser('customer');
        $cake = $this->makeService(name: 'Cake', price: 50);
        $package = $this->makePackage([[$cake, 1, 45, 50]]);
        $single = $this->makeService(name: 'Single', price: 30);

        $this->actingAs($customer)->postJson('/api/cart/packages', ['package_id' => $package->id])->assertCreated();
        $this->actingAs($customer)->postJson('/api/cart', ['service_id' => $single->id])->assertCreated();

        // Without the event the bag cannot be paid.
        $this->actingAs($customer)->postJson('/api/checkout', ['location' => ['lat' => 31.95, 'lng' => 35.91]])
            ->assertUnprocessable()->assertJsonValidationErrors('event');

        // Preview: the package is priced for the event, with the area's delivery once per provider.
        $event = ['event_date' => '2027-01-09', 'event_time' => '18:00', 'delivery_area' => 'Abdoun'];
        $preview = $this->actingAs($customer)->postJson('/api/checkout/preview', ['event' => $event])->assertOk()->json('data');
        $this->assertTrue($preview['payable']);
        $packageLine = collect($preview['lines'])->firstWhere('type', 'package');
        $this->assertSame('2027-01-09', $packageLine['event_date']);
        $this->assertFalse($packageLine['own_date']);
        $this->assertSame('48.000', $packageLine['total']); // 45 + delivery 3

        // A day the provider blocked: the package line says why and nothing can be paid.
        \App\Models\BlockedDate::create(['vendor_id' => $this->vendor->id, 'blocked_date' => '2027-01-10']);
        $closed = $this->actingAs($customer)->postJson('/api/checkout/preview', ['event' => ['event_date' => '2027-01-10'] + $event])->json('data');
        $this->assertFalse($closed['payable']);
        $this->assertNotEmpty(collect($closed['lines'])->firstWhere('type', 'package')['problem']);

        // Paid: the package's booking carries the Checkout event, like the service's.
        $group = $this->actingAs($customer)->postJson('/api/checkout', ['event' => $event + ['event_end_time' => '22:00'], 'location' => ['lat' => 31.95, 'lng' => 35.91]])
            ->assertCreated()->json('data.checkout_group');
        $this->payLatestSession();
        $orders = Order::with('item')->where('checkout_group', $group)->orderBy('id')->get();
        $this->assertCount(2, $orders);
        foreach ($orders as $order) {
            $this->assertSame('2027-01-09', $order->item->event_date->toDateString());
            $this->assertSame('18:00:00', $order->item->start_time);
            $this->assertSame('Abdoun', $order->delivery_area);
            $this->assertSame('22:00:00', $order->event_end_time);
        }
        $this->assertSame($package->id, $orders->first(fn ($o) => $o->item->service_id === $cake->id)->item->package_id);
        $this->actingAs($customer)->getJson('/api/cart')->assertJsonCount(0, 'data');
    }

    public function test_provider_limits_count_the_package_and_the_services_together(): void
    {
        $this->vendor->forceFill(['max_daily_bookings' => 1])->save();
        $customer = $this->makeUser('customer');
        $package = $this->makePackage([[$this->makeService(name: 'Cake'), 1, 45, 50]]);
        $this->actingAs($customer)->postJson('/api/cart/packages', ['package_id' => $package->id])->assertCreated();
        $this->actingAs($customer)->postJson('/api/cart', ['service_id' => $this->makeService(name: 'Box')->id])->assertCreated();

        // One place a day for this provider: the package and the service can't both be on the 9th.
        $preview = $this->actingAs($customer)->postJson('/api/checkout/preview', ['event' => ['event_date' => '2027-01-09', 'event_time' => '18:00', 'delivery_area' => 'Abdoun']])->json('data');
        $this->assertFalse($preview['payable']);
        $this->assertSame(1, collect($preview['lines'])->where('available', false)->count());
    }
}
