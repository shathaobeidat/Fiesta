<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CheckoutAttempt;
use App\Models\FinancialTransaction;
use App\Models\Order;
use App\Models\Service;
use App\Models\ServiceRule;
use App\Models\User;
use App\Notifications\NewBookingForProvider;
use App\Services\Booking\BookingLifecycle;
use App\Services\Payments\StripeGateway;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Fakes\FakeStripeGateway;
use Tests\TestCase;

/**
 * Customer account → bag → checkout → Stripe payment → booking tracking.
 * Stripe is replaced by FakeStripeGateway; webhooks are signed like real ones.
 * "Today" is frozen at Saturday 2027-01-02 10:00 (Amman time).
 */
class BookingFlowTest extends TestCase
{
    use RefreshDatabase;

    private FakeStripeGateway $stripe;
    private User $vendor;
    private User $customer;
    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-02 10:00', 'Asia/Amman'));
        config([
            'fiesta.commission_rate' => 10,
            'services.stripe.webhook_secret' => 'whsec_test_secret',
            'fiesta.frontend_url' => 'http://localhost:5173',
        ]);

        $this->stripe = new FakeStripeGateway;
        $this->app->instance(StripeGateway::class, $this->stripe);

        $category = new Category(['name' => 'Sweets', 'slug' => 'sweets']);
        $category->is_active = true;
        $category->save();

        $this->vendor = $this->user('vendor', [
            'business_name' => 'Maison Lulu',
            'phone' => '+962790000111',
            'delivery_zones' => [['area' => 'Abdoun', 'area_ar' => 'عبدون', 'fee' => 3]],
        ]);
        $this->customer = $this->user('customer');

        $this->service = new Service([
            'vendor_id' => $this->vendor->id, 'category_id' => $category->id,
            'name' => 'Styled Dessert Table', 'price' => 4.5, 'pricing_method' => 'per_person',
            'options' => [['key' => 'cake', 'name' => 'Centerpiece cake', 'price' => 30]],
        ]);
        $this->service->is_active = true;
        $this->service->save();

        ServiceRule::create([
            'service_id' => $this->service->id, 'min_quantity' => 15, 'max_quantity' => 60, 'advance_notice_days' => 3,
            'daily_limit' => 1, 'weekly_limit' => 20, // one booking a day (it used to be one Saturday time)
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function user(string $role, array $attributes = []): User
    {
        $user = new User(array_merge(['name' => 'Lina Haddad', 'email' => $role.Str::random(6).'@example.test', 'password' => 'Secret123'], $attributes));
        $user->forceFill(['role' => $role, 'is_active' => true, 'vendor_approval_status' => $role === 'vendor' ? 'approved' : null])->save();

        return $user;
    }

    private function line(array $overrides = []): array
    {
        return array_merge([
            'service_id' => $this->service->id,
            'event_date' => '2027-01-09', // Saturday
            'start_time' => '16:00',
            'guest_count' => 30,
            'options' => ['cake'],
            'delivery_area' => 'Abdoun',
            'event_address' => 'Abdoun, Street 5, Building 12',
            'notes' => 'Pastel pink theme',
        ], $overrides);
    }

    /** Puts one line in the bag and checks out; returns the checkout group. */
    private function checkout(?User $customer = null): string
    {
        $customer ??= $this->customer;
        $this->actingAs($customer)->postJson('/api/cart', $this->line())->assertCreated();

        return $this->actingAs($customer)->postJson('/api/checkout', ['location' => ['lat' => 31.95, 'lng' => 35.91]])->assertCreated()->json('data.checkout_group');
    }

    private function webhook(string $type, array $session, string $secret = 'whsec_test_secret')
    {
        $payload = json_encode(['id' => 'evt_'.Str::random(8), 'object' => 'event', 'type' => $type, 'data' => ['object' => $session]]);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        return $this->call('POST', '/api/stripe/webhook', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            'CONTENT_TYPE' => 'application/json',
        ], $payload);
    }

    // ---- Accounts ------------------------------------------------------------

    public function test_a_visitor_can_register_and_is_always_a_customer(): void
    {
        $this->withHeader('Origin', 'http://localhost')->postJson('/api/auth/register', [
            'name' => 'Rania Saleh', 'email' => 'rania.new@example.test', 'phone' => '+962 79 000 0005',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123',
            'role' => 'admin', 'is_active' => true, // must be ignored
        ])->assertCreated()->assertJsonPath('data.role', 'customer');

        $this->assertSame('customer', User::where('email', 'rania.new@example.test')->value('role'));
        $this->assertAuthenticated();
    }

    public function test_login_accepts_customers_and_approved_providers_only(): void
    {
        $origin = ['Origin' => 'http://localhost'];

        $this->withHeaders($origin)->postJson('/api/auth/login', ['email' => $this->customer->email, 'password' => 'wrong-pass1'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->withHeaders($origin)->postJson('/api/auth/login', ['email' => $this->user('admin')->email, 'password' => 'Secret123'])
            ->assertUnprocessable();
        $pending = $this->user('vendor');
        $pending->forceFill(['vendor_approval_status' => 'pending'])->save();
        $this->withHeaders($origin)->postJson('/api/auth/login', ['email' => $pending->email, 'password' => 'Secret123'])
            ->assertUnprocessable();
        $this->withHeaders($origin)->postJson('/api/auth/login', ['email' => $this->vendor->email, 'password' => 'Secret123'])
            ->assertOk()->assertJsonPath('data.role', 'vendor');
        auth()->guard('web')->logout();
        $this->withHeaders($origin)->postJson('/api/auth/login', ['email' => $this->customer->email, 'password' => 'Secret123'])
            ->assertOk()->assertJsonPath('data.id', $this->customer->id);
    }

    public function test_the_provider_moves_a_paid_booking_forward_and_can_cancel(): void
    {
        $group = $this->checkout();

        // Not paid yet: there is no booking at all, so the provider sees nothing.
        $this->assertSame(0, Order::where('checkout_group', $group)->count());
        $this->actingAs($this->vendor)->getJson('/api/vendor/bookings')->assertOk()->assertJsonCount(0, 'data');
        $this->webhook('checkout.session.completed', $this->stripe->markPaid(array_key_last($this->stripe->sessions)))->assertNoContent();
        $order = Order::where('checkout_group', $group)->sole();

        $this->actingAs($this->vendor)->getJson('/api/vendor/bookings')->assertOk()
            ->assertJsonPath('data.0.id', $order->id)
            ->assertJsonPath('data.0.next_status', 'prepare')
            ->assertJsonPath('data.0.map_url', 'https://www.google.com/maps/search/?api=1&query=31.95,35.91');

        // Only the next stage, one step at a time: Preparing → Ready → Completed (on the event day).
        $this->actingAs($this->vendor)->patchJson("/api/vendor/bookings/{$order->id}/status", ['status' => 'ready'])->assertUnprocessable();
        $this->actingAs($this->vendor)->patchJson("/api/vendor/bookings/{$order->id}/status", ['status' => 'prepare'])->assertOk()->assertJsonPath('data.status', 'prepare');
        $this->actingAs($this->vendor)->patchJson("/api/vendor/bookings/{$order->id}/status", ['status' => 'ready'])->assertOk()->assertJsonPath('data.next_status', 'delivered');
        $this->actingAs($this->vendor)->patchJson("/api/vendor/bookings/{$order->id}/status", ['status' => 'delivered'])->assertUnprocessable();
        $this->actingAs($this->vendor)->patchJson("/api/vendor/bookings/{$order->id}/status", ['status' => 'in_progress'])->assertUnprocessable();
        $this->assertNotNull($order->fresh()->ready_at);

        // Other providers and customers cannot touch it.
        $this->actingAs($this->user('vendor'))->patchJson("/api/vendor/bookings/{$order->id}/status", ['status' => 'delivered'])->assertNotFound();
        $this->actingAs($this->customer)->getJson('/api/vendor/bookings')->assertForbidden();

        // Cancel: full refund, shown under "cancelled".
        $this->actingAs($this->vendor)->postJson("/api/vendor/bookings/{$order->id}/cancel", ['reason' => 'The oven broke down.'])
            ->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->actingAs($this->vendor)->getJson('/api/vendor/bookings?view=cancelled')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_customer_areas_are_protected(): void
    {
        $this->getJson('/api/cart')->assertUnauthorized();
        $this->getJson('/api/me/bookings')->assertUnauthorized();
        $this->actingAs($this->vendor)->getJson('/api/cart')->assertForbidden();
    }

    // ---- Bag ------------------------------------------------------------------

    public function test_bag_checks_availability_and_shows_live_prices(): void
    {
        $this->actingAs($this->customer)->postJson('/api/cart', $this->line(['event_date' => '2027-01-03']))
            ->assertUnprocessable()->assertJsonValidationErrors('start_time'); // too soon

        $this->actingAs($this->customer)->postJson('/api/cart', $this->line(['start_time' => '09:00']))
            ->assertUnprocessable()->assertJsonValidationErrors('start_time'); // before the working hours (10:00–23:00)

        $this->actingAs($this->customer)->postJson('/api/cart', $this->line())->assertCreated();

        // 4.500 × 30 + 30.000 cake + 3.000 delivery = 168.000
        $this->actingAs($this->customer)->getJson('/api/cart')
            ->assertOk()
            ->assertJsonPath('meta.count', 1)
            ->assertJsonPath('meta.total', '168.000')
            ->assertJsonPath('data.0.available', true)
            ->assertJsonPath('data.0.end_time', null); // only hourly services have an end time
    }

    // ---- Checkout & payment ---------------------------------------------------

    public function test_checkout_opens_a_payment_page_and_keeps_the_bag_until_paid(): void
    {
        $group = $this->checkout();

        // No booking and no reservation before payment: the line stays in the bag.
        $this->assertSame(0, Order::count());
        $this->assertSame(1, $this->customer->cartItems()->count());
        $attempt = CheckoutAttempt::where('checkout_group', $group)->sole();
        $this->assertSame('open', $attempt->status);
        $this->assertSame('168.000', (string) $attempt->amount);
        $this->assertSame('cs_test_1', $attempt->stripe_session_id);

        // One line per booking, charged in USD at the fixed rate (168.000 JOD × 1.41 = 236.88 USD); the booking stays in JOD.
        $line = $this->stripe->created[0]['params']['line_items'][0];
        $this->assertSame('usd', $line['price_data']['currency']);
        $this->assertSame(23688, $line['price_data']['unit_amount']);
        $this->assertStringEndsWith('/bag?payment=cancelled', $this->stripe->created[0]['params']['cancel_url']);

        $this->actingAs($this->customer)->getJson('/api/me/bookings')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_paid_checkout_creates_independent_bookings_with_snapshots_and_commission(): void
    {
        $group = $this->checkout();
        $this->webhook('checkout.session.completed', $this->stripe->markPaid('cs_test_1'))->assertNoContent();

        $order = Order::with('item')->where('checkout_group', $group)->sole();

        $this->assertSame('active', $order->status);
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame($this->vendor->id, $order->vendor_id);
        $this->assertSame('165.000', $order->subtotal);
        $this->assertSame('3.000', $order->delivery_fee);
        $this->assertSame('168.000', $order->total_amount);
        // 10% of the service amount (165.000); the delivery fee is excluded.
        $this->assertSame('16.500', $order->commission_amount);
        $this->assertSame('Pastel pink theme', $order->notes);
        $this->assertSame('4.500', $order->item->unit_price_snapshot);
        $this->assertSame(30, $order->item->quantity);
        $this->assertNull($order->item->end_time); // only hourly services have an end time

        // The paid line left the bag; the payment is recorded once, as paid.
        $this->assertSame(0, $this->customer->cartItems()->count());
        $this->assertSame(1, $order->payments()->where('status', 'paid')->count());
        $this->assertSame('paid', CheckoutAttempt::where('checkout_group', $group)->value('status'));
    }

    public function test_nothing_is_reserved_until_payment_succeeds(): void
    {
        $this->checkout(); // the 16:00 slot has capacity 1; this booking is not paid yet

        // Another customer can still choose and check out the same slot.
        $other = $this->user('customer');
        $this->actingAs($other)->postJson('/api/cart', $this->line())->assertCreated();
        $this->actingAs($other)->postJson('/api/checkout', ['location' => ['lat' => 31.95, 'lng' => 35.91]])->assertCreated();

        // Once one payment succeeds, the slot is taken for everybody else.
        $this->webhook('checkout.session.completed', $this->stripe->markPaid('cs_test_2'));
        $this->actingAs($this->user('customer'))->postJson('/api/cart', $this->line())
            ->assertUnprocessable()->assertJsonValidationErrors('start_time');
    }

    public function test_second_payment_for_a_taken_slot_is_refunded_automatically(): void
    {
        $first = $this->checkout();
        $other = $this->user('customer');
        $second = $this->checkout($other);

        $this->webhook('checkout.session.completed', $this->stripe->markPaid('cs_test_2'))->assertNoContent();
        $this->webhook('checkout.session.completed', $this->stripe->markPaid('cs_test_1'))->assertNoContent();

        $winner = Order::where('checkout_group', $second)->sole();
        $loser = Order::where('checkout_group', $first)->sole();

        $this->assertSame('active', $winner->status);
        $this->assertSame('cancelled', $loser->status);
        $this->assertSame('refunded', $loser->payment_status);
        $this->assertSame('The time was booked by another customer before this payment completed.', $loser->cancellation_reason);
        $this->assertSame([['payment_intent' => 'pi_test_cs_test_1', 'amount' => 168000]], $this->stripe->refunds);
        $this->assertSame(0, $loser->transactions()->where('type', 'platform_commission')->count());

        // It is listed under Cancelled with its refund, never under Upcoming or Completed.
        $this->actingAs($this->customer)->getJson('/api/me/bookings?filter=cancelled')->assertJsonPath('data.0.id', $loser->id);
        $this->actingAs($this->customer)->getJson('/api/me/bookings?filter=completed')->assertJsonCount(0, 'data');
        $this->actingAs($this->customer)->getJson('/api/me/bookings')->assertJsonCount(0, 'data');
        $this->actingAs($this->customer)->getJson("/api/me/bookings/{$loser->id}")
            ->assertOk()
            ->assertJsonPath('data.refund.status', 'refunded')
            ->assertJsonPath('data.refund.amount', '168.000');
    }

    public function test_signed_webhook_confirms_the_booking_once(): void
    {
        $group = $this->checkout();
        $session = $this->stripe->markPaid('cs_test_1');

        $this->webhook('checkout.session.completed', $session)->assertNoContent();
        $this->webhook('checkout.session.completed', $session)->assertNoContent(); // Stripe may retry

        $order = Order::where('checkout_group', $group)->sole(); // one booking, not two
        $this->assertSame('active', $order->status);
        $this->assertSame('paid', $order->payment_status);
        $this->assertNotNull($order->active_at);

        $this->assertSame(1, FinancialTransaction::where('order_id', $order->id)->where('type', 'platform_commission')->count());
        $this->assertSame('16.500', FinancialTransaction::where('order_id', $order->id)->where('type', 'platform_commission')->value('amount'));
        $this->assertSame('151.500', FinancialTransaction::where('order_id', $order->id)->where('type', 'vendor_earning')->value('amount'));
        $this->assertSame('pi_test_cs_test_1', $order->payments()->value('stripe_payment_intent_id'));
    }

    public function test_webhook_with_a_bad_signature_or_wrong_amount_changes_nothing(): void
    {
        $group = $this->checkout();

        $this->webhook('checkout.session.completed', $this->stripe->markPaid('cs_test_1'), 'whsec_wrong')->assertStatus(400);
        $this->webhook('checkout.session.completed', $this->stripe->markPaid('cs_test_1', 1000))->assertNoContent();

        $this->assertSame(0, Order::count());
        $this->assertSame('open', CheckoutAttempt::where('checkout_group', $group)->value('status'));
        $this->assertSame(1, $this->customer->cartItems()->count());
    }

    public function test_returning_from_stripe_confirms_even_without_webhook(): void
    {
        $group = $this->checkout();
        $this->stripe->markPaid('cs_test_1');

        $this->actingAs($this->customer)->getJson("/api/checkout/{$group}?session_id=cs_test_1")
            ->assertOk()
            ->assertJsonPath('data.paid', true)
            ->assertJsonPath('data.bookings.0.status', 'active')
            ->assertJsonPath('data.bookings.0.provider.phone', '+962790000111');
    }

    public function test_a_new_checkout_closes_the_older_page_so_the_bag_is_paid_once(): void
    {
        $this->checkout();
        $second = $this->actingAs($this->customer)->postJson('/api/checkout', ['location' => ['lat' => 31.95, 'lng' => 35.91]])->assertCreated()->json('data.checkout_group');

        $this->assertSame(['cs_test_1'], $this->stripe->expired);
        $this->assertSame(['expired', 'open'], CheckoutAttempt::orderBy('id')->pluck('status')->all());

        $this->webhook('checkout.session.completed', $this->stripe->markPaid('cs_test_2'))->assertNoContent();
        $this->assertSame(1, Order::count());
        $this->assertSame($second, Order::value('checkout_group'));
        $this->assertSame(0, $this->customer->cartItems()->count());
    }

    public function test_leaving_the_stripe_page_keeps_the_bag_and_creates_nothing(): void
    {
        $group = $this->checkout();

        $this->webhook('checkout.session.expired', array_merge($this->stripe->sessions['cs_test_1'], ['status' => 'expired']))->assertNoContent();

        $this->assertSame('expired', CheckoutAttempt::where('checkout_group', $group)->value('status'));
        $this->assertSame(0, Order::count());
        $this->assertSame(1, $this->customer->cartItems()->count());
        $this->actingAs($this->customer)->getJson('/api/me/bookings?filter=upcoming')->assertJsonCount(0, 'data');
        $this->actingAs($this->customer)->getJson('/api/me/bookings?filter=completed')->assertJsonCount(0, 'data');
        $this->actingAs($this->customer)->getJson('/api/me/bookings?filter=cancelled')->assertJsonCount(0, 'data');
        $this->actingAs($this->customer)->getJson('/api/me/bookings?filter=awaiting_payment')->assertUnprocessable();
    }

    public function test_checkout_without_stripe_keys_keeps_the_bag(): void
    {
        $this->stripe->configured = false;
        $this->actingAs($this->customer)->postJson('/api/cart', $this->line())->assertCreated();

        $this->actingAs($this->customer)->postJson('/api/checkout', ['location' => ['lat' => 31.95, 'lng' => 35.91]])->assertUnprocessable()->assertJsonValidationErrors('payment');
        $this->assertSame(1, $this->customer->cartItems()->count());
        $this->assertSame(0, Order::count());
    }

    // ---- Automation --------------------------------------------------------------

    public function test_abandoned_payment_pages_close_and_the_bag_can_be_paid_later(): void
    {
        $group = $this->checkout();

        $this->travel(32)->minutes();
        $this->assertSame(1, app(BookingLifecycle::class)->expireAbandonedCheckouts());
        $this->assertSame('expired', CheckoutAttempt::where('checkout_group', $group)->value('status'));
        $this->assertSame(0, Order::count());

        // The bag still holds the line, so the customer simply checks out again.
        $this->assertSame(1, $this->customer->cartItems()->count());
        $this->actingAs($this->customer)->postJson('/api/checkout', ['location' => ['lat' => 31.95, 'lng' => 35.91]])->assertCreated();
    }

    public function test_paid_bookings_complete_after_the_service_time_and_earnings_become_available(): void
    {
        $group = $this->checkout();
        $this->webhook('checkout.session.completed', $this->stripe->markPaid('cs_test_1'));

        // No end time (not hourly) and no event end time: delivered once the event day is over.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-09 23:58', 'Asia/Amman'));
        $this->assertSame(0, app(BookingLifecycle::class)->deliverFinished());

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-10 00:01', 'Asia/Amman'));
        $this->assertSame(1, app(BookingLifecycle::class)->deliverFinished());

        $order = Order::where('checkout_group', $group)->sole();
        $this->assertSame('delivered', $order->status);
        $this->assertSame(2, $order->transactions()->where('status', 'available')->count());
    }

    // ---- Favorites -------------------------------------------------------------

    public function test_customer_can_toggle_favorite_services(): void
    {
        $toggle = fn () => $this->actingAs($this->customer)->postJson('/api/me/favorites/toggle', ['type' => 'service', 'id' => $this->service->id]);

        $toggle()->assertOk()->assertJsonPath('data.favorited', true);
        $this->actingAs($this->customer)->getJson('/api/me/favorites')
            ->assertOk()->assertJsonPath('meta.service_ids.0', $this->service->id)->assertJsonPath('data.services.0.id', $this->service->id);

        $toggle()->assertOk()->assertJsonPath('data.favorited', false);
        $toggle()->assertOk()->assertJsonPath('data.favorited', true); // re-adding works (no unique clash)

        $this->actingAs($this->customer)->postJson('/api/me/favorites/toggle', ['type' => 'package', 'id' => 9999])->assertNotFound();
    }

    // ---- My bookings -----------------------------------------------------------

    public function test_customers_only_see_their_own_bookings_with_a_timeline(): void
    {
        $group = $this->checkout();
        $this->webhook('checkout.session.completed', $this->stripe->markPaid('cs_test_1'));
        $id = Order::where('checkout_group', $group)->value('id');

        $this->actingAs($this->customer)->getJson('/api/me/bookings')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.price.total', '168.000')
            ->assertJsonMissingPath('data.0.commission_amount');

        $this->actingAs($this->customer)->getJson("/api/me/bookings/{$id}")
            ->assertOk()
            ->assertJsonPath('data.timeline.0.status', 'active')
            ->assertJsonPath('data.timeline.0.reached', true)
            ->assertJsonPath('data.timeline.1.reached', false);

        $this->actingAs($this->user('customer'))->getJson("/api/me/bookings/{$id}")->assertNotFound();
    }

    public function test_the_provider_is_emailed_with_the_event_location_once_paid(): void
    {
        Notification::fake();
        $group = $this->checkout();
        Notification::assertNothingSent(); // nothing before the payment

        $this->webhook('checkout.session.completed', $this->stripe->markPaid(array_key_last($this->stripe->sessions)))->assertNoContent();

        $order = Order::where('checkout_group', $group)->sole();
        Notification::assertSentTo($this->vendor, NewBookingForProvider::class, function (NewBookingForProvider $n) use ($order) {
            $mail = $n->toMail($this->vendor);

            return $n->order->is($order)
                && $mail->actionUrl === 'https://www.google.com/maps/search/?api=1&query=31.95,35.91'
                && str_contains(implode(' ', $mail->introLines), 'Abdoun');
        });
        Notification::assertSentTimes(NewBookingForProvider::class, 1);
    }
}
