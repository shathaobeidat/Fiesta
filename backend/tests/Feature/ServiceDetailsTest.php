<?php

namespace Tests\Feature;

use App\Models\BlockedDate;
use App\Models\Category;
use App\Models\Order;
use App\Models\Service;
use App\Models\ServiceRule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BooksServices;
use Tests\TestCase;

/**
 * Services pages (approved 2026-12-04): category specifications, customer choices,
 * adding to the bag without a date (merging identical lines), one event at Checkout, reviews.
 * "Today" = Saturday 2027-01-02; the trait's services are open every day within working hours.
 */
class ServiceDetailsTest extends TestCase
{
    use BooksServices;
    use RefreshDatabase;

    private User $customer;
    private Service $cake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBooking();
        $this->customer = $this->makeUser('customer');

        // A per-kg cake with a required flavour and an optional tier choice.
        $this->cake = $this->makeService(name: 'Cake', price: 18);
        $this->cake->forceFill([
            'pricing_method' => 'per_item',
            'specifications' => [
                'flavors' => ['en' => 'Vanilla, chocolate', 'ar' => 'فانيلا، شوكولاتة'],
                'edited_photos' => ['en' => 'Must not show on a cake', 'ar' => 'x'], // not a sweets field
            ],
            'choice_groups' => [
                ['key' => 'flavor', 'name' => 'Flavour', 'required' => true, 'options' => [
                    ['key' => 'vanilla', 'name' => 'Vanilla', 'price' => 0],
                    ['key' => 'pistachio', 'name' => 'Pistachio', 'price' => 3],
                ]],
                ['key' => 'tiers', 'name' => 'Tiers', 'required' => false, 'options' => [
                    ['key' => 'two', 'name' => 'Two tiers', 'price' => 10],
                ]],
            ],
        ])->save();
        ServiceRule::where('service_id', $this->cake->id)->update(['min_quantity' => 2, 'max_quantity' => 10]);
    }

    protected function tearDown(): void
    {
        $this->tearDownBooking();
        parent::tearDown();
    }

    private function addCake(array $overrides = [])
    {
        return $this->actingAs($this->customer)->postJson('/api/cart', array_merge([
            'service_id' => $this->cake->id, 'quantity' => 3, 'choices' => ['flavor' => 'vanilla'], 'notes' => 'Name: Lina',
        ], $overrides));
    }

    private function event(array $overrides = []): array
    {
        return array_merge(['event_date' => '2027-01-09', 'event_time' => '18:00', 'delivery_area' => 'Abdoun', 'event_address' => 'Abdoun, Street 5'], $overrides);
    }

    public function test_details_show_only_the_categorys_specifications_and_the_choices(): void
    {
        $this->getJson("/api/services/{$this->cake->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.specifications')
            ->assertJsonPath('data.specifications.0.label', 'Flavours')
            ->assertJsonPath('data.specifications.0.value_ar', 'فانيلا، شوكولاتة')
            ->assertJsonPath('data.choice_groups.0.options.1.price', '3.000')
            ->assertJsonPath('data.quantity_based', true)
            ->assertJsonPath('data.booking_rules.advance_notice_days', 1);
    }

    public function test_choices_are_priced_by_the_backend_and_validated(): void
    {
        $url = "/api/services/{$this->cake->id}/quote";

        // 3 kg × 18 + pistachio 3 + two tiers 10; no area yet → no delivery fee.
        $this->postJson($url, ['quantity' => 3, 'choices' => ['flavor' => 'pistachio', 'tiers' => 'two']])
            ->assertOk()->assertJsonPath('data.total', '67.000')->assertJsonPath('data.choices_amount', '13.000');

        $this->postJson($url, ['quantity' => 3])->assertUnprocessable()->assertJsonValidationErrors('choices.flavor');
        $this->postJson($url, ['quantity' => 3, 'choices' => ['flavor' => 'mango']])->assertUnprocessable()->assertJsonValidationErrors('choices.flavor');
        $this->postJson($url, ['quantity' => 3, 'choices' => ['flavor' => 'vanilla', 'glitter' => 'yes']])->assertUnprocessable()->assertJsonValidationErrors('choices');
    }

    public function test_same_service_with_same_choices_merges_instead_of_duplicating(): void
    {
        $this->addCake()->assertCreated()->assertJsonPath('meta.merged', false)->assertJsonPath('data.event_date', null);
        $this->addCake(['quantity' => 2])->assertOk()->assertJsonPath('meta.merged', true)->assertJsonPath('data.quantity', 5);

        // Different flavour or different notes → its own line.
        $this->addCake(['choices' => ['flavor' => 'pistachio']])->assertCreated();
        $this->addCake(['notes' => 'Name: Omar'])->assertCreated();
        $this->assertSame(3, $this->customer->cartItems()->count());

        // The merged quantity must stay within the provider's limit (5 + 6 > 10).
        $this->addCake(['quantity' => 6])->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->assertSame(5, $this->customer->cartItems()->whereJsonContains('choices->flavor', 'vanilla')->where('notes', 'Name: Lina')->value('quantity'));
    }

    public function test_fixed_price_services_are_not_multiplied(): void
    {
        $arch = $this->makeService(name: 'Balloon arch', price: 95); // fixed price
        $add = fn () => $this->actingAs($this->customer)->postJson('/api/cart', ['service_id' => $arch->id, 'quantity' => 4]);

        $add()->assertCreated()->assertJsonPath('data.quote.total', '95.000');
        $add()->assertOk()->assertJsonPath('meta.merged', true)->assertJsonPath('data.quote.total', '95.000');
        $this->assertSame(1, $this->customer->cartItems()->count());
    }

    public function test_checkout_picks_one_event_for_the_bag(): void
    {
        $this->addCake()->assertCreated();
        $box = $this->makeService(name: 'Box', price: 20);
        $this->actingAs($this->customer)->postJson('/api/cart', ['service_id' => $box->id])->assertCreated();

        // Without event details the services cannot be booked.
        $this->actingAs($this->customer)->postJson('/api/checkout', ['location' => ['lat' => 31.95, 'lng' => 35.91]])->assertUnprocessable()->assertJsonValidationErrors('event');

        // Preview: each service starts at the event time (18:00), with the area's delivery fee.
        $preview = $this->actingAs($this->customer)->postJson('/api/checkout/preview', ['event' => $this->event()])->assertOk()->json('data');
        $this->assertTrue($preview['payable']);
        $this->assertSame(['18:00', '18:00'], array_column($preview['lines'], 'start_time'));
        $this->assertSame('57.000', $preview['lines'][0]['total']); // 3 × 18 + delivery 3
        $this->assertSame('80.000', $preview['total']);          // 57 + (20 + 3)

        // A day the provider blocked: shown, with a reason, not payable.
        BlockedDate::create(['vendor_id' => $this->vendor->id, 'blocked_date' => '2027-01-11']);
        $closed =$this->actingAs($this->customer)->postJson('/api/checkout/preview', ['event' => $this->event(['event_date' => '2027-01-11'])])->json('data');
        $this->assertFalse($closed['payable']);
        $this->assertNotEmpty($closed['lines'][0]['problem']);

        // The location is required; the optional end time must come after the start.
        $this->actingAs($this->customer)->postJson('/api/checkout', ['event' => $this->event()])
            ->assertUnprocessable()->assertJsonValidationErrors('location');
        $this->actingAs($this->customer)->postJson('/api/checkout', ['event' => $this->event(), 'location' => ['lat' => 48.85, 'lng' => 2.35]])
            ->assertUnprocessable()->assertJsonValidationErrors(['location.lat', 'location.lng']);
        $this->actingAs($this->customer)->postJson('/api/checkout', ['event' => $this->event(['event_end_time' => '17:00']), 'location' => ['lat' => 31.95, 'lng' => 35.91]])
            ->assertUnprocessable()->assertJsonValidationErrors('event.event_end_time');

        // Pay: bookings carry the event's date, end time, location, address and the customer's choices.
        $group = $this->actingAs($this->customer)->postJson('/api/checkout', ['event' => $this->event(['event_end_time' => '21:30']), 'location' => ['lat' => 31.9539, 'lng' => 35.9106]])->assertCreated()->json('data.checkout_group');
        $this->assertSame(2, $this->customer->cartItems()->count()); // still in the bag until paid
        $this->payLatestSession();
        $cakeOrder = Order::with('item')->where('checkout_group', $group)->get()->first(fn ($o) => $o->item->service_id === $this->cake->id);
        $this->assertSame('21:30:00', $cakeOrder->event_end_time);
        $this->assertEquals(31.9539, (float) $cakeOrder->location_lat);
        $this->assertEquals(35.9106, (float) $cakeOrder->location_lng);
        $this->assertSame('2027-01-09', $cakeOrder->item->event_date->toDateString());
        $this->assertSame('18:00:00', $cakeOrder->item->start_time); // the event time
        $this->assertSame('Abdoun, Street 5', $cakeOrder->event_address);
        $this->assertSame('Flavour: Vanilla', collect($cakeOrder->item->options_snapshot)->firstWhere('key', 'flavor:vanilla')['name']);
        $this->assertSame(0, $this->customer->cartItems()->count());
    }

    public function test_checkout_respects_provider_limits_across_bag_lines(): void
    {
        $this->vendor->forceFill(['max_daily_bookings' => 1])->save();
        $this->addCake()->assertCreated();
        $this->actingAs($this->customer)->postJson('/api/cart', ['service_id' => $this->makeService(name: 'Box')->id])->assertCreated();

        $preview = $this->actingAs($this->customer)->postJson('/api/checkout/preview', ['event' => $this->event()])->json('data');
        $this->assertSame([true, false], array_column($preview['lines'], 'available'));
    }

    public function test_reviews_only_after_a_delivered_booking_once(): void
    {
        $order = $this->bookAndPay($this->customer, $this->makeService(name: 'Photos'));
        $serviceId = $order->item->service_id;

        $this->actingAs($this->customer)->getJson("/api/me/services/{$serviceId}/review")->assertJsonPath('data.booking_id', null);
        $this->actingAs($this->customer)->postJson("/api/me/bookings/{$order->id}/review", ['rating' => 5])
            ->assertUnprocessable()->assertJsonValidationErrors('booking');

        $order->forceFill(['status' => Order::STATUS_DELIVERED, 'delivered_at' => now()])->save();
        $this->actingAs($this->customer)->getJson("/api/me/services/{$serviceId}/review")->assertJsonPath('data.booking_id', $order->id);

        $this->actingAs($this->customer)->postJson("/api/me/bookings/{$order->id}/review", ['rating' => 6])->assertUnprocessable()->assertJsonValidationErrors('rating');
        $this->actingAs($this->customer)->postJson("/api/me/bookings/{$order->id}/review", ['rating' => 4])->assertCreated()->assertJsonPath('data.comment', null);
        $this->actingAs($this->customer)->postJson("/api/me/bookings/{$order->id}/review", ['rating' => 5, 'comment' => 'Again'])
            ->assertUnprocessable()->assertJsonValidationErrors('booking');

        $this->actingAs($this->makeUser('customer'))->postJson("/api/me/bookings/{$order->id}/review", ['rating' => 5])->assertNotFound();
        $this->getJson("/api/services/{$serviceId}")->assertJsonPath('data.rating', 4)->assertJsonPath('data.reviews_count', 1);
    }

    public function test_a_cancelled_booking_can_be_reviewed_but_open_stages_cannot(): void
    {
        $service = $this->makeService(name: 'Balloons');
        $open = $this->bookAndPay($this->customer, $service);

        // Pending to prepare, preparing and ready: no review yet (and none through the API either).
        foreach (['active', 'prepare', 'ready'] as $status) {
            $open->forceFill(['status' => $status])->save();
            $this->actingAs($this->customer)->getJson("/api/me/bookings/{$open->id}")->assertJsonPath('data.can_review', false);
            $this->actingAs($this->customer)->postJson("/api/me/bookings/{$open->id}/review", ['rating' => 5])->assertUnprocessable()->assertJsonValidationErrors('booking');
        }

        // Cancelled: the customer may review it, once.
        $cancelled = $this->bookAndPay($this->customer, $service, '2027-01-10');
        app(\App\Services\Booking\CancellationService::class)->cancel($cancelled, $this->vendor, 'Supplier issue');
        $this->actingAs($this->customer)->getJson("/api/me/bookings/{$cancelled->id}")->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.can_review', true);
        $this->actingAs($this->customer)->postJson("/api/me/bookings/{$cancelled->id}/review", ['rating' => 3, 'comment' => 'Kind refund'])->assertCreated();
        $this->actingAs($this->customer)->getJson("/api/me/bookings/{$cancelled->id}")->assertJsonPath('data.can_review', false);
        $this->actingAs($this->makeUser('customer'))->postJson("/api/me/bookings/{$cancelled->id}/review", ['rating' => 1])->assertNotFound();
    }
}
