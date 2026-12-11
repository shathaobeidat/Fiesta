<?php

namespace Tests\Feature;

use App\Models\BlockedDate;
use App\Models\Category;
use App\Models\EventType;
use App\Models\FinancialTransaction;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BooksServices;
use Tests\TestCase;

/**
 * Provider dashboard API (2026-12-08): overview, bookings, services, availability,
 * earnings and business profile. "Today" is Saturday 2027-01-02 10:00 in Amman.
 */
class VendorDashboardTest extends TestCase
{
    use BooksServices;
    use RefreshDatabase;

    private User $customer;
    private User $rival;
    private Service $cake;
    private Service $rivalService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBooking();
        $this->customer = $this->makeUser('customer', ['phone' => '+962790000222']);
        $this->rival = $this->makeUser('vendor', ['business_name' => 'Rival Sweets', 'delivery_zones' => [['area' => 'Abdoun', 'fee' => 3]]]);
        $this->cake = $this->makeService(null, 'Celebration Cake');
        $this->rivalService = $this->makeService($this->rival, 'Rival Cake');
    }

    protected function tearDown(): void
    {
        $this->tearDownBooking();
        parent::tearDown();
    }

    private function asVendor(?User $vendor = null)
    {
        return $this->actingAs($vendor ?? $this->vendor);
    }

    // ---- Access ----------------------------------------------------------------

    public function test_only_active_approved_providers_can_use_the_dashboard(): void
    {
        $this->getJson('/api/vendor/overview')->assertUnauthorized();
        $this->actingAs($this->customer)->getJson('/api/vendor/overview')->assertForbidden();

        $pending = $this->makeUser('vendor');
        $pending->forceFill(['vendor_approval_status' => 'pending'])->save();
        $this->actingAs($pending)->getJson('/api/vendor/services')->assertForbidden();

        $inactive = $this->makeUser('vendor');
        $inactive->forceFill(['is_active' => false])->save();
        $this->actingAs($inactive)->getJson('/api/vendor/profile')->assertForbidden();
    }

    // ---- Overview and bookings ---------------------------------------------------

    public function test_overview_counts_only_this_providers_paid_bookings(): void
    {
        $this->bookAndPay($this->customer, $this->cake, '2027-01-03');
        $this->bookAndPay($this->customer, $this->cake, '2027-01-09');
        $this->checkoutService($this->makeUser('customer'), $this->cake, '2027-01-10'); // not paid: no booking, never counted
        $this->bookAndPay($this->customer, $this->rivalService, '2027-01-03'); // another provider

        // Newly paid bookings start as "active" (Pending to prepare); sales are what customers paid (2 × 53).
        $this->asVendor()->getJson('/api/vendor/overview')->assertOk()
            ->assertJsonPath('data.today', '2027-01-02')
            ->assertJsonPath('data.period', ['range' => '30d', 'from' => '2026-12-04', 'to' => '2027-01-02'])
            ->assertJsonPath('data.metrics', ['pending_to_prepare' => 2, 'active_bookings' => 0, 'ready' => 0, 'delivered' => 0, 'cancelled' => 0, 'total_sales' => '106.000'])
            ->assertJsonPath('data.stages.0', ['status' => 'active', 'count' => 2]);
    }

    public function test_bookings_list_keeps_its_default_shape_and_supports_search_dates_and_pages(): void
    {
        $first = $this->bookAndPay($this->customer, $this->cake, '2027-01-03');
        $second = $this->bookAndPay($this->customer, $this->cake, '2027-01-09');

        // Existing callers: every booking of the view, soonest first, with counts and earnings.
        $this->asVendor()->getJson('/api/vendor/bookings')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('meta.counts.active', 2)
            ->assertJsonMissingPath('meta.total');

        $this->asVendor()->getJson('/api/vendor/bookings?per_page=5&search='.$second->order_reference)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('meta.total', 1)->assertJsonPath('meta.counts.active', 2);

        $this->asVendor()->getJson('/api/vendor/bookings?page=1&date_from=2027-01-05&date_to=2027-01-31')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.event_date', '2027-01-09');

        $this->asVendor()->getJson('/api/vendor/bookings?page=1&search=Celebration')->assertJsonPath('meta.total', 2);
        $this->asVendor()->getJson('/api/vendor/bookings?page=1&date_from=2027-02-01&date_to=2027-01-01')->assertUnprocessable();

        // Another provider sees none of them.
        $this->asVendor($this->rival)->getJson('/api/vendor/bookings?page=1&search=Celebration')->assertJsonPath('meta.total', 0);
    }

    public function test_booking_detail_is_owner_scoped_and_shows_contact_and_earning(): void
    {
        $order = $this->bookAndPay($this->customer, $this->cake);

        $this->asVendor()->getJson("/api/vendor/bookings/{$order->id}")->assertOk()
            ->assertJsonPath('data.reference', $order->order_reference)
            ->assertJsonPath('data.customer.phone', '+962790000222')
            ->assertJsonPath('data.earning', '48.000')
            ->assertJsonPath('data.earning_status', 'pending')
            ->assertJsonPath('data.delivery_area', 'Abdoun')
            ->assertJsonPath('data.timeline.0.status', 'active');

        $this->asVendor($this->rival)->getJson("/api/vendor/bookings/{$order->id}")->assertNotFound();

        // A checkout that is not paid creates no booking, so the provider has nothing to see.
        $group = $this->checkoutService($this->makeUser('customer'), $this->cake, '2027-01-10');
        $this->assertSame(0, Order::where('checkout_group', $group)->count());
        $this->asVendor()->getJson('/api/vendor/bookings')->assertJsonCount(1, 'data');
    }

    public function test_the_server_says_when_the_event_day_stages_become_available(): void
    {
        $order = $this->bookAndPay($this->customer, $this->cake);
        $this->asVendor()->patchJson("/api/vendor/bookings/{$order->id}/status", ['status' => 'prepare'])->assertOk();
        $this->asVendor()->patchJson("/api/vendor/bookings/{$order->id}/status", ['status' => 'ready'])->assertOk()
            ->assertJsonPath('data.next_status', 'delivered')
            ->assertJsonPath('data.next_action', ['status' => 'delivered', 'available' => false, 'available_from' => '2027-01-09', 'reason' => 'event_day']);
        $this->asVendor()->patchJson("/api/vendor/bookings/{$order->id}/status", ['status' => 'delivered'])->assertUnprocessable();
        $this->asVendor()->patchJson("/api/vendor/bookings/{$order->id}/status", ['status' => 'in_progress'])->assertUnprocessable(); // no such stage

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-09 15:00', 'Asia/Amman'));
        $this->asVendor()->getJson("/api/vendor/bookings/{$order->id}")->assertJsonPath('data.next_action.available', true);
        $this->asVendor()->patchJson("/api/vendor/bookings/{$order->id}/status", ['status' => 'delivered'])->assertOk()
            ->assertJsonPath('data.earning_status', 'available')
            ->assertJsonPath('data.next_action', null);

        $this->asVendor()->getJson('/api/vendor/earnings')->assertJsonPath('data.totals.available', '48.000');
        $this->asVendor()->getJson('/api/vendor/overview')->assertJsonPath('data.metrics.delivered', 1);
    }

    public function test_a_cancellation_with_a_pending_refund_is_reported_as_such(): void
    {
        $order = $this->bookAndPay($this->customer, $this->cake);
        $this->stripe->failRefunds = true;

        $this->asVendor()->postJson("/api/vendor/bookings/{$order->id}/cancel", ['reason' => '   '])->assertUnprocessable();
        $this->asVendor()->postJson("/api/vendor/bookings/{$order->id}/cancel", ['reason' => str_repeat('a', 501)])->assertUnprocessable();

        $this->asVendor()->postJson("/api/vendor/bookings/{$order->id}/cancel", ['reason' => ' The oven broke down. '])->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.refund_status', 'pending')
            ->assertJsonPath('data.cancellation_reason', 'The oven broke down.')
            ->assertJsonPath('data.earning_status', 'failed')
            ->assertJsonPath('data.can_cancel', false);

        // The voided earning is not counted anywhere.
        $this->asVendor()->getJson('/api/vendor/earnings')->assertJsonPath('data.totals.pending', '0.000');
        $this->asVendor()->getJson('/api/vendor/overview')->assertJsonPath('data.metrics.pending_to_prepare', 0)->assertJsonPath('data.metrics.cancelled', 1)
            ->assertJsonPath('data.metrics.total_sales', '0.000');
        $this->asVendor()->getJson('/api/vendor/bookings?view=cancelled')->assertJsonPath('data.0.refund_status', 'pending');

        // When Stripe accepts the refund, the booking reads as refunded.
        $this->stripe->failRefunds = false;
        $second = $this->bookAndPay($this->customer, $this->cake, '2027-01-10');
        $this->asVendor()->postJson("/api/vendor/bookings/{$second->id}/cancel", ['reason' => 'Closed'])->assertOk()
            ->assertJsonPath('data.refund_status', 'refunded');
    }

    // ---- Services ----------------------------------------------------------------

    private function servicePayload(array $overrides = []): array
    {
        $birthday = EventType::firstOrCreate(['slug' => 'birthday'], ['name' => 'Birthday']);

        return array_merge([
            'category_id' => $this->category->id,
            'name' => 'Mini Dessert Box',
            'name_ar' => 'بوكس حلويات صغير',
            'description' => 'Twelve bite-size desserts.',
            'price' => '12.500',
            'pricing_method' => 'per_item',
            'options' => [['name' => 'Gift ribbon', 'price' => 1.5]],
            'inclusions' => [['en' => 'Gift box', 'ar' => 'علبة هدية']],
            'specifications' => ['flavors' => ['en' => 'Chocolate, vanilla', 'ar' => 'شوكولاتة، فانيلا']],
            'choice_groups' => [['name' => 'Size', 'required' => true, 'options' => [['name' => 'Small', 'price' => 0], ['name' => 'Large', 'price' => 4]]]],
            'event_type_ids' => [$birthday->id],
            'min_quantity' => 1,
            'max_quantity' => 20,
        ], $overrides);
    }

    public function test_a_provider_creates_and_edits_their_own_services(): void
    {
        $created = $this->asVendor()->postJson('/api/vendor/services', $this->servicePayload())->assertCreated()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.visibility.hidden_reason', 'inactive')
            ->assertJsonPath('data.options.0.key', 'gift_ribbon')
            ->assertJsonPath('data.choice_groups.0.options.1.key', 'large')
            ->assertJsonPath('data.price', '12.500');
        $id = $created->json('data.id');
        $this->assertNotContains('no_slots', $created->json('data.visibility.warnings')); // weekly times are gone
        $this->assertSame($this->vendor->id, Service::find($id)->vendor_id);

        // Hidden until the provider shows it; then the public catalogue serves it.
        $this->getJson("/api/services/{$id}")->assertNotFound();
        $this->asVendor()->patchJson("/api/vendor/services/{$id}", ['is_active' => true])->assertOk()->assertJsonPath('data.visibility.public', true);
        $this->getJson("/api/services/{$id}")->assertOk()->assertJsonPath('data.name', 'Mini Dessert Box');

        // An edit keeps option keys and reaches the public page.
        $this->asVendor()->patchJson("/api/vendor/services/{$id}", ['name' => 'Dessert Box', 'options' => [['key' => 'gift_ribbon', 'name' => 'Silk ribbon', 'price' => 2]]])
            ->assertOk()->assertJsonPath('data.options.0.key', 'gift_ribbon');
        $this->getJson("/api/services/{$id}")->assertJsonPath('data.name', 'Dessert Box');

        $this->asVendor()->getJson('/api/vendor/services')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.form.pricing_methods.0', 'fixed');
    }

    public function test_service_validation_and_ownership(): void
    {
        $this->asVendor()->postJson('/api/vendor/services', $this->servicePayload(['specifications' => ['edited_photos' => ['en' => '40']]]))
            ->assertUnprocessable()->assertJsonValidationErrors('specifications');
        $this->asVendor()->postJson('/api/vendor/services', $this->servicePayload(['min_quantity' => 10, 'max_quantity' => 2]))
            ->assertUnprocessable()->assertJsonValidationErrors('max_quantity');
        $this->asVendor()->postJson('/api/vendor/services', $this->servicePayload(['price' => '1.2345']))
            ->assertUnprocessable()->assertJsonValidationErrors('price');

        $hiddenCategory = new Category(['name' => 'Paused', 'slug' => 'paused']);
        $hiddenCategory->is_active = false;
        $hiddenCategory->save();
        $this->asVendor()->postJson('/api/vendor/services', $this->servicePayload(['category_id' => $hiddenCategory->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('category_id');

        // Another provider's service does not exist for this provider.
        $this->asVendor()->getJson("/api/vendor/services/{$this->rivalService->id}")->assertNotFound();
        $this->asVendor()->patchJson("/api/vendor/services/{$this->rivalService->id}", ['is_active' => false])->assertNotFound();
        $this->assertTrue($this->rivalService->fresh()->is_active);
    }

    public function test_edits_never_change_saved_bookings(): void
    {
        $order = $this->bookAndPay($this->customer, $this->cake);

        $this->asVendor()->patchJson("/api/vendor/services/{$this->cake->id}", ['name' => 'Renamed Cake', 'price' => 80])->assertOk();

        $this->asVendor()->getJson("/api/vendor/bookings/{$order->id}")
            ->assertJsonPath('data.service', 'Celebration Cake')
            ->assertJsonPath('data.unit_price', '50.000');
    }

    public function test_hidden_occasions_stay_attached_when_a_provider_saves(): void
    {
        $hidden = EventType::create(['name' => 'Katb Kitab', 'slug' => 'katb-kitab']);
        $this->cake->eventTypes()->attach($hidden->id);
        $hidden->forceFill(['is_active' => false])->save();
        $engagement = EventType::create(['name' => 'Engagement', 'slug' => 'engagement']);

        $this->asVendor()->patchJson("/api/vendor/services/{$this->cake->id}", ['event_type_ids' => [$engagement->id]])->assertOk()
            ->assertJsonPath('data.event_type_ids', [$engagement->id]);
        $this->assertEqualsCanonicalizing([$hidden->id, $engagement->id], $this->cake->eventTypes()->pluck('event_types.id')->all());

        // A hidden occasion cannot be chosen; removing and adding back reuses the unique pivot row.
        $this->asVendor()->patchJson("/api/vendor/services/{$this->cake->id}", ['event_type_ids' => [$hidden->id]])->assertUnprocessable();
        $birthday = EventType::create(['name' => 'Birthday', 'slug' => 'birthday']);
        $this->asVendor()->patchJson("/api/vendor/services/{$this->cake->id}", ['event_type_ids' => [$birthday->id]])->assertOk();
        $this->asVendor()->patchJson("/api/vendor/services/{$this->cake->id}", ['event_type_ids' => [$engagement->id, $birthday->id]])->assertOk()
            ->assertJsonPath('data.event_type_ids', [$engagement->id, $birthday->id]);
    }

    // ---- Availability ------------------------------------------------------------

    public function test_blocks_preview_their_impact_and_reach_the_public_calendar(): void
    {
        $order = $this->bookAndPay($this->customer, $this->cake);
        $second = $this->makeService(null, 'Cupcake Tower');

        // Preview: nothing saved, the paid booking on that date is listed.
        $this->asVendor()->postJson('/api/vendor/availability/blocks', ['date' => '2027-01-09', 'preview' => true])->assertOk()
            ->assertJsonPath('saved', false)
            ->assertJsonPath('impact.0.booking_id', $order->id)
            ->assertJsonPath('impact.0.type', 'blocked_date');
        $this->assertSame(0, BlockedDate::count());

        // Service-specific block: only that service closes.
        $block = $this->asVendor()->postJson('/api/vendor/availability/blocks', ['date' => '2027-01-10', 'service_id' => $second->id, 'reason' => 'Supplier holiday'])
            ->assertCreated()->assertJsonPath('data.scope', 'service')->json('data.id');
        $this->assertNull(BlockedDate::find($block)->vendor_id);
        $this->assertSame('blocked', $this->day($second, '2027-01-10')['reason']);
        $this->assertNull($this->day($this->cake, '2027-01-10')['reason']);

        // Provider-wide block: every service closes; the existing booking is kept.
        $this->asVendor()->postJson('/api/vendor/availability/blocks', ['date' => '2027-01-09'])->assertCreated()->assertJsonPath('data.scope', 'provider');
        $this->assertSame('blocked', $this->day($this->cake, '2027-01-09')['reason']);
        $this->assertSame('active', $order->fresh()->status);
        $this->asVendor()->postJson('/api/vendor/availability/blocks', ['date' => '2027-01-09'])->assertUnprocessable();
        $this->asVendor()->postJson('/api/vendor/availability/blocks', ['date' => '2027-01-01'])->assertUnprocessable();
        $this->asVendor()->postJson('/api/vendor/availability/blocks', ['date' => '2027-01-12', 'service_id' => $this->rivalService->id])->assertNotFound();

        $this->asVendor()->getJson('/api/vendor/availability?month=2027-01&service_id='.$this->cake->id)->assertOk()
            ->assertJsonCount(2, 'data.blocks')
            ->assertJsonPath('data.bookings.0.id', $order->id)
            ->assertJsonPath('data.calendar.8.reason', 'blocked');
        $this->asVendor()->getJson('/api/vendor/availability?service_id='.$this->rivalService->id)->assertNotFound();

        // Another provider cannot remove these blocks.
        $this->asVendor($this->rival)->deleteJson("/api/vendor/availability/blocks/{$block}")->assertNotFound();
        $this->asVendor()->deleteJson("/api/vendor/availability/blocks/{$block}")->assertOk();
        $this->assertNull($this->day($second, '2027-01-10')['reason']);
    }

    public function test_monthly_blocks_repeat_are_listed_apart_and_prevent_duplicates(): void
    {
        $january = $this->bookAndPay($this->customer, $this->cake);              // Saturday 2027-01-09
        $february = $this->bookAndPay($this->customer, $this->cake, '2027-02-09');
        $url = '/api/vendor/availability/blocks';

        // Preview of "the 9th of every month": the paid bookings on every coming 9th are listed, nothing is saved.
        $impact = $this->asVendor()->postJson($url, ['date' => '2027-01-09', 'repeat_monthly' => true, 'preview' => true])->assertOk()
            ->assertJsonPath('saved', false)->json('impact');
        $this->assertEqualsCanonicalizing([$january->id, $february->id], array_column($impact, 'booking_id'));
        $this->assertSame(0, BlockedDate::count());

        $rule = $this->asVendor()->postJson($url, ['date' => '2027-01-09', 'repeat_monthly' => true, 'reason' => 'Family day'])->assertCreated()
            ->assertJsonPath('data.repeat_monthly', true)->assertJsonPath('data.day', 9)->assertJsonPath('data.scope', 'provider')->json('data.id');

        // Paid bookings are never cancelled by a block.
        $this->assertSame(['active', 'active'], [$january->fresh()->status, $february->fresh()->status]);

        // Duplicates: a second monthly rule for the 9th, or a one-time date the rule already covers.
        $this->asVendor()->postJson($url, ['date' => '2027-03-09', 'repeat_monthly' => true])->assertUnprocessable()->assertJsonValidationErrors('date');
        $this->asVendor()->postJson($url, ['date' => '2027-02-09'])->assertUnprocessable()->assertJsonValidationErrors('date');
        // A different day, or the same day for one service only, is a different rule.
        $this->asVendor()->postJson($url, ['date' => '2027-01-08'])->assertCreated()->assertJsonPath('data.repeat_monthly', false);
        $this->asVendor()->postJson($url, ['date' => '2027-01-09', 'repeat_monthly' => true, 'service_id' => $this->cake->id])->assertCreated();

        // The public calendar: every 9th from January on, into the next year; other days stay open.
        foreach (['2027-01-09', '2027-03-09', '2027-12-09', '2028-01-09'] as $date) {
            $this->assertSame('blocked', $this->day($this->cake, $date)['reason'], $date);
        }
        $this->assertTrue($this->day($this->cake, '2027-03-10')['bookable']);
        $this->assertTrue($this->day($this->cake, '2027-02-08')['bookable']); // the one-time block was January only
        $this->assertTrue($this->day($this->rivalService, '2027-03-09')['bookable']); // other providers are not affected
        $this->asVendor()->postJson('/api/cart', [])->assertForbidden(); // (providers don't book; customers are checked below)
        $this->actingAs($this->customer)->postJson('/api/cart', $this->bookingLine($this->cake, '2027-03-09'))->assertUnprocessable();

        // The page: this month's days (once and monthly) and the list of monthly rules.
        $feb = $this->asVendor()->getJson('/api/vendor/availability?month=2027-02&service_id='.$this->cake->id)->assertOk()->json('data');
        $this->assertSame(['2027-02-09', '2027-02-09'], array_column($feb['blocks'], 'date'));
        $this->assertSame([true, true], array_column($feb['blocks'], 'repeat_monthly'));
        $this->assertCount(2, $feb['recurring']);
        $this->assertSame('blocked', collect($feb['calendar'])->firstWhere('date', '2027-02-09')['reason']);
        $jan = $this->asVendor()->getJson('/api/vendor/availability?month=2027-01')->assertOk()->json('data');
        $this->assertSame(['2027-01-08', '2027-01-09', '2027-01-09'], array_column($jan['blocks'], 'date'));

        // The 31st skips shorter months.
        $this->asVendor()->postJson($url, ['date' => '2027-01-31', 'repeat_monthly' => true, 'service_id' => $this->cake->id])->assertCreated();
        $this->assertTrue($this->day($this->cake, '2027-04-30')['bookable']);
        $this->assertSame('blocked', $this->day($this->cake, '2027-05-31')['reason']);
        $this->assertNotContains('2027-02-31', array_column($this->asVendor()->getJson('/api/vendor/availability?month=2027-02')->json('data.blocks'), 'date'));

        // Removing the provider-wide rule reopens the 9th (the cake's own rule still holds it).
        $this->asVendor($this->rival)->deleteJson("{$url}/{$rule}")->assertNotFound();
        $this->asVendor()->deleteJson("{$url}/{$rule}")->assertOk();
        $this->assertSame('blocked', $this->day($this->cake, '2027-03-09')['reason']);
        $second = $this->makeService(null, 'Cupcake Tower');
        $this->assertTrue($this->day($second, '2027-03-09')['bookable']);
    }

    public function test_service_rules_and_limits_show_affected_bookings_before_saving(): void
    {
        $order = $this->bookAndPay($this->customer, $this->cake);
        $this->bookAndPay($this->customer, $this->cake);

        $payload = ['advance_notice_days' => 2, 'daily_limit' => 1, 'weekly_limit' => 3, 'preview' => true];
        $impact = $this->asVendor()->patchJson("/api/vendor/services/{$this->cake->id}/availability", $payload)->assertOk()
            ->assertJsonPath('saved', false)->json('impact');
        $this->assertSame(['service_daily_limit'], array_values(array_unique(array_column($impact, 'type'))));
        $this->assertContains($order->id, array_column($impact, 'booking_id'));

        // Weekly times are no longer part of the rules: sending them changes nothing.
        $this->asVendor()->patchJson("/api/vendor/services/{$this->cake->id}/availability", array_merge($payload, [
            'preview' => false, 'weekly_slots' => [['day' => 'sun', 'start' => '10:00', 'end' => '14:00', 'capacity' => 2]],
        ]))->assertOk()->assertJsonPath('saved', true)->assertJsonPath('data.rule.advance_notice_days', 2)->assertJsonMissingPath('data.rule.weekly_slots');
        $this->assertSame(2, Order::where('vendor_id', $this->vendor->id)->where('status', 'active')->count()); // bookings stay intact
        $this->assertTrue($this->day($this->cake, '2027-01-15')['bookable']); // a Friday: every day is open

        $this->asVendor()->patchJson("/api/vendor/services/{$this->rivalService->id}/availability", array_merge($payload, ['preview' => false]))->assertNotFound();

        // Provider-wide limits.
        $this->asVendor()->patchJson('/api/vendor/availability/limits', ['max_daily_bookings' => 1, 'max_weekly_bookings' => 5, 'preview' => true])
            ->assertOk()->assertJsonPath('impact.0.type', 'provider_daily_limit')->assertJsonPath('saved', false);
        $this->asVendor()->patchJson('/api/vendor/availability/limits', ['max_daily_bookings' => 4, 'max_weekly_bookings' => 2])->assertUnprocessable();
        $this->asVendor()->patchJson('/api/vendor/availability/limits', ['max_daily_bookings' => null, 'max_weekly_bookings' => 10])->assertOk();
        $this->assertSame(10, $this->vendor->fresh()->max_weekly_bookings);

        // "All services" rule: an advance notice for every service (the longer notice wins); removing it reopens.
        $this->assertTrue($this->day($this->rivalService, '2027-01-09')['bookable'] ?? true);
        $this->asVendor()->patchJson('/api/vendor/availability/limits', ['max_daily_bookings' => null, 'max_weekly_bookings' => null, 'advance_notice_days' => 10])
            ->assertOk()->assertJsonPath('data.advance_notice_days', 10);
        $this->assertSame('too_soon', $this->day($this->cake, '2027-01-09')['reason']);
        $this->assertTrue($this->day($this->rivalService, '2027-01-09')['bookable']); // other providers unaffected
        $this->asVendor()->patchJson('/api/vendor/availability/limits', ['max_daily_bookings' => null, 'max_weekly_bookings' => null, 'advance_notice_days' => null])->assertOk();
        $this->assertNotSame('too_soon', $this->day($this->cake, '2027-01-20')['reason']);
    }

    private function day(Service $service, string $date): array
    {
        $days = $this->getJson("/api/services/{$service->id}/availability/month?month=".substr($date, 0, 7))->assertOk()->json('data.days');

        return collect($days)->firstWhere('date', $date);
    }

    // ---- Earnings and profile ------------------------------------------------------

    public function test_earnings_totals_ledger_and_recorded_payouts(): void
    {
        $order = $this->bookAndPay($this->customer, $this->cake);
        $cancelled = $this->bookAndPay($this->customer, $this->cake, '2027-01-10');
        $this->asVendor()->postJson("/api/vendor/bookings/{$cancelled->id}/cancel", ['reason' => 'Double booked'])->assertOk();
        $this->bookAndPay($this->customer, $this->rivalService);

        FinancialTransaction::create(['vendor_id' => $this->vendor->id, 'type' => 'vendor_payout', 'amount' => '20.000', 'currency' => 'JOD', 'status' => 'paid', 'transaction_reference' => 'TRF-1', 'payment_method' => 'bank_transfer', 'paid_at' => now()]);
        FinancialTransaction::create(['vendor_id' => $this->rival->id, 'type' => 'vendor_payout', 'amount' => '99.000', 'currency' => 'JOD', 'status' => 'paid', 'transaction_reference' => 'TRF-2', 'payment_method' => 'bank_transfer', 'paid_at' => now()]);

        $this->asVendor()->getJson('/api/vendor/earnings')->assertOk()
            ->assertJsonPath('data.totals', ['pending' => '48.000', 'available' => '0.000', 'paid_out' => '20.000', 'payouts_pending' => '0.000'])
            ->assertJsonCount(2, 'data.ledger')
            ->assertJsonCount(1, 'data.payouts')
            ->assertJsonPath('data.payouts.0.reference', 'TRF-1')
            ->assertJsonPath('meta.total', 2);

        $this->asVendor()->getJson('/api/vendor/earnings?status=failed')->assertJsonCount(1, 'data.ledger')
            ->assertJsonPath('data.ledger.0.booking.id', $cancelled->id);
        $this->asVendor()->getJson('/api/vendor/earnings?status=pending')->assertJsonPath('data.ledger.0.booking.id', $order->id);
    }

    public function test_profile_updates_only_business_fields_and_reaches_the_public_page(): void
    {
        $this->asVendor()->patchJson('/api/vendor/profile', [
            'business_name' => 'Maison Lulu Patisserie',
            'business_name_ar' => 'ميزون لولو',
            // Image links are no longer accepted here (logo and portfolio are uploaded): ignored.
            'business_logo_url' => 'https://images.unsplash.com/photo-1558326567-98ae2405596b',
            'portfolio' => ['https://images.unsplash.com/photo-1'],
            'delivery_zones' => [['area' => 'Abdoun', 'area_ar' => 'عبدون', 'fee' => 3], ['area' => 'Khalda', 'fee' => '2.250']],
            'role' => 'admin', 'is_active' => false, 'vendor_approval_status' => 'pending', 'max_daily_bookings' => 99,
        ])->assertOk()
            ->assertJsonPath('data.business_name', 'Maison Lulu Patisserie')
            ->assertJsonPath('data.business_logo_url', null)
            ->assertJsonPath('data.portfolio', [])
            ->assertJsonPath('data.delivery_zones.1', ['area' => 'Khalda', 'area_ar' => null, 'fee' => 2.25]);

        $fresh = $this->vendor->fresh();
        $this->assertSame('vendor', $fresh->role);
        $this->assertTrue($fresh->is_active);
        $this->assertSame('approved', $fresh->vendor_approval_status);
        $this->assertNull($fresh->max_daily_bookings);

        $this->getJson("/api/providers/{$this->vendor->id}")->assertOk()
            ->assertJsonPath('data.name', 'Maison Lulu Patisserie')
            ->assertJsonPath('data.areas.1', ['area' => 'Khalda', 'area_ar' => null]);

        $this->asVendor()->patchJson('/api/vendor/profile', ['delivery_zones' => [['area' => 'Abdoun', 'fee' => 1], ['area' => 'abdoun', 'fee' => 2]]])->assertUnprocessable();
        $this->asVendor()->patchJson('/api/vendor/profile', ['business_logo_url' => 'javascript:alert(1)'])->assertOk();
        $this->assertNull($this->vendor->fresh()->business_logo);
        $this->asVendor()->patchJson('/api/vendor/profile', ['business_name' => ''])->assertUnprocessable();
    }

    // ---- Overview layout (2026-12-08) ------------------------------------------------

    public function test_overview_cards_stages_trend_and_priority_use_real_bookings(): void
    {
        // Paid at Saturday 2027-01-02 10:00 Amman (07:00 UTC).
        $a = $this->bookAndPay($this->customer, $this->cake, '2027-01-10'); // Sunday
        $b = $this->bookAndPay($this->customer, $this->cake, '2027-01-03'); // Sunday, sooner
        $c = $this->bookAndPay($this->customer, $this->cake, '2027-01-09');
        $d = $this->bookAndPay($this->customer, $this->cake, '2027-01-03');
        $e = $this->bookAndPay($this->customer, $this->cake, '2027-01-16');
        $this->bookAndPay($this->customer, $this->rivalService, '2027-01-03'); // another provider

        foreach ([$a, $b, $c] as $order) {
            $this->asVendor()->patchJson("/api/vendor/bookings/{$order->id}/status", ['status' => 'prepare'])->assertOk();
        }
        $this->asVendor()->patchJson("/api/vendor/bookings/{$c->id}/status", ['status' => 'ready'])->assertOk();
        $this->asVendor()->postJson("/api/vendor/bookings/{$e->id}/cancel", ['reason' => 'Closed that week'])->assertOk();

        $overview = $this->asVendor()->getJson('/api/vendor/overview?range=today')->assertOk()
            ->assertJsonPath('data.metrics', ['pending_to_prepare' => 1, 'active_bookings' => 2, 'ready' => 1, 'delivered' => 0, 'cancelled' => 1, 'total_sales' => '212.000'])
            ->json('data');

        // The stages are the open bookings, in fulfilment order.
        $this->assertSame([['status' => 'active', 'count' => 1], ['status' => 'prepare', 'count' => 2], ['status' => 'ready', 'count' => 1]], $overview['stages']);

        // Priority: being prepared now, soonest event first.
        $this->assertSame([$b->id, $a->id], array_column($overview['priority'], 'id'));
        $this->assertSame($this->customer->name, $overview['priority'][0]['customer']['name']);

        // Today: hours 00:00 → 10:00 (now) in Amman, all five paid at 10:00.
        $this->assertSame('hour', $overview['trend']['unit']);
        $this->assertCount(11, $overview['trend']['buckets']);
        $this->assertSame(['key' => '10:00', 'count' => 5], $overview['trend']['buckets'][10]);

        // 7 days: one bucket per day, ending today; a custom range before these payments is empty.
        $week = $this->asVendor()->getJson('/api/vendor/overview?range=7d')->assertOk()->json('data');
        $this->assertSame(['from' => '2026-12-27', 'to' => '2027-01-02'], ['from' => $week['period']['from'], 'to' => $week['period']['to']]);
        $this->assertSame('day', $week['trend']['unit']);
        $this->assertCount(7, $week['trend']['buckets']);
        $this->assertSame(['key' => '2027-01-02', 'count' => 5], $week['trend']['buckets'][6]);
        $this->asVendor()->getJson('/api/vendor/overview?range=custom&date_from=2026-12-01&date_to=2026-12-31')
            ->assertJsonPath('data.metrics.pending_to_prepare', 0)->assertJsonPath('data.trend.total', 0)->assertJsonCount(31, 'data.trend.buckets');
        $this->asVendor()->getJson('/api/vendor/overview?range=custom&date_from=2027-01-01')->assertUnprocessable();
        $this->asVendor()->getJson('/api/vendor/overview?range=custom&date_from=2027-01-01&date_to=2027-01-05')->assertUnprocessable(); // after today

        // Prepare → ready: it leaves the priority table and Ready grows.
        $this->asVendor()->patchJson("/api/vendor/bookings/{$b->id}/status", ['status' => 'ready'])->assertOk();
        $this->asVendor()->getJson('/api/vendor/overview')
            ->assertJsonPath('data.metrics.ready', 2)
            ->assertJsonCount(1, 'data.priority')
            ->assertJsonPath('data.priority.0.id', $a->id);

        // The cards' filtered lists.
        $this->asVendor()->getJson('/api/vendor/bookings?view=active&status=active&page=1')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $d->id);
        $this->asVendor()->getJson('/api/vendor/bookings?view=active&status=ready&page=1')->assertJsonPath('meta.total', 2);
        $this->asVendor()->getJson('/api/vendor/bookings?view=delivered&status=ready')->assertUnprocessable();
    }

}
