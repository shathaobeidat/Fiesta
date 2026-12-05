<?php

namespace Tests\Feature;

use App\Models\BlockedDate;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Package;
use App\Models\PackageItem;
use App\Models\Service;
use App\Models\ServiceRule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Customer catalog API: visibility, filters, server-side pricing and availability.
 * Runs against the separate "fiesta_testing" database (see phpunit.xml).
 *
 * "Today" is frozen at Saturday 2027-01-02 10:00 (Amman time).
 */
class CatalogApiTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;
    private User $vendor;
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-02 10:00', 'Asia/Amman'));

        $this->category = $this->category('Sweets', 'حلويات');
        $this->vendor = $this->vendor();
        $this->customer = $this->user('customer');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    // ---- Fixtures ----------------------------------------------------------

    private function category(string $name, string $nameAr, bool $active = true): Category
    {
        $category = new Category(['name' => $name, 'name_ar' => $nameAr, 'slug' => Str::slug($name)]);
        $category->is_active = $active;
        $category->save();

        return $category;
    }

    private function user(string $role, array $overrides = []): User
    {
        $user = new User(array_merge([
            'name' => 'Test '.ucfirst($role),
            'email' => $role.Str::random(8).'@example.test',
            'password' => 'Secret123',
        ], $overrides));
        $user->forceFill([
            'role' => $role,
            'is_active' => $overrides['is_active'] ?? true,
            'vendor_approval_status' => $role === 'vendor' ? ($overrides['vendor_approval_status'] ?? 'approved') : null,
        ])->save();

        return $user;
    }

    private function vendor(array $overrides = []): User
    {
        return $this->user('vendor', array_merge([
            'business_name' => 'Sukkar Patisserie',
            'business_name_ar' => 'سكّر للحلويات',
            'business_city' => 'Amman',
            'delivery_zones' => [
                ['area' => 'Abdoun', 'area_ar' => 'عبدون', 'fee' => 3],
                ['area' => 'Zarqa', 'area_ar' => 'الزرقاء', 'fee' => 7],
            ],
        ], $overrides));
    }

    private function service(array $overrides = [], array $rule = []): Service
    {
        $service = new Service(array_merge([
            'vendor_id' => $this->vendor->id,
            'category_id' => $this->category->id,
            'name' => 'Styled Dessert Table',
            'name_ar' => 'طاولة حلويات كاملة',
            'description' => 'A complete dessert table.',
            'price' => 4.5,
            'pricing_method' => 'per_person',
            'pricing_unit' => 'per guest',
            'images' => ['https://images.unsplash.com/photo-1'],
            'options' => [['key' => 'cake_centerpiece', 'name' => 'Centerpiece cake', 'name_ar' => 'كيكة رئيسية', 'price' => 30]],
        ], $overrides));
        $service->is_active = $overrides['is_active'] ?? true;
        $service->save();

        $slots = [];
        foreach (['sat', 'sun', 'mon', 'tue', 'wed', 'thu'] as $day) {
            $slots[] = ['day' => $day, 'start' => '10:00', 'end' => '14:00', 'capacity' => 2];
            $slots[] = ['day' => $day, 'start' => '16:00', 'end' => '20:00', 'capacity' => 2];
        }

        ServiceRule::create(array_merge([
            'service_id' => $service->id,
            'min_quantity' => 15,
            'max_quantity' => 60,
            'advance_notice_days' => 3,
            'daily_limit' => 3,
            'weekly_limit' => 8,
            'weekly_slots' => $slots,
        ], $rule));

        return $service->fresh();
    }

    /** A booking that occupies capacity (or not, depending on its state). */
    private function booking(Service $service, string $date, string $time, string $status = 'confirmed', ?string $expiresAt = null): void
    {
        $order = new Order(['customer_id' => $this->customer->id]);
        $order->forceFill([
            'order_reference' => 'FST-'.Str::upper(Str::random(8)),
            'vendor_id' => $service->vendor_id,
            'total_amount' => 100,
            'status' => $status,
            'payment_status' => $status === 'pending_payment' || $status === 'expired' ? 'pending' : 'paid',
            'expires_at' => $expiresAt,
        ])->save();

        OrderItem::create([
            'order_id' => $order->id,
            'service_id' => $service->id,
            'service_name_snapshot' => $service->name,
            'quantity' => 1,
            'event_date' => $date,
            'start_time' => $time,
            'unit_price_snapshot' => 100,
            'total_price_snapshot' => 100,
        ]);
    }

    private function slot(array $day, string $start): array
    {
        return collect($day['slots'])->firstWhere('start', $start);
    }

    // ---- Visibility & filters ---------------------------------------------

    public function test_only_bookable_services_are_listed(): void
    {
        $visible = $this->service();
        $this->service(['name' => 'Hidden inactive', 'is_active' => false]);

        $pending = $this->vendor(['vendor_approval_status' => 'pending']);
        $this->service(['name' => 'Pending vendor', 'vendor_id' => $pending->id]);

        $suspended = $this->vendor(['is_active' => false]);
        $this->service(['name' => 'Suspended vendor', 'vendor_id' => $suspended->id]);

        $inactiveCategory = $this->category('Gifts', 'هدايا', false);
        $this->service(['name' => 'Inactive category', 'category_id' => $inactiveCategory->id]);

        $this->getJson('/api/services')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $visible->id)
            ->assertJsonPath('data.0.price', '4.500')
            ->assertJsonPath('data.0.provider.name', 'Sukkar Patisserie')
            ->assertJsonPath('data.0.category.slug', 'sweets');
    }

    public function test_services_can_be_filtered_by_category_and_searched_in_arabic(): void
    {
        $sweets = $this->service();
        $gifts = $this->category('Gifts', 'هدايا');
        $hamper = $this->service(['name' => 'Luxury Gift Hamper', 'name_ar' => 'سلة هدايا فاخرة', 'category_id' => $gifts->id, 'pricing_method' => 'fixed', 'price' => 45]);

        $this->getJson('/api/services?category=gifts')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $hamper->id);
        $this->getJson('/api/services?q='.urlencode('طاولة'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $sweets->id);
        // Provider name is searchable too: both services belong to "سكّر للحلويات".
        $this->getJson('/api/services?q='.urlencode('للحلويات'))->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/services?sort=price_desc')->assertOk()->assertJsonPath('data.0.id', $hamper->id);
        $this->getJson('/api/services?category=unknown')->assertUnprocessable();
    }

    public function test_service_details_are_returned_and_hidden_services_are_404(): void
    {
        $service = $this->service();
        $hidden = $this->service(['name' => 'Hidden', 'is_active' => false]);

        $this->getJson("/api/services/{$service->id}")
            ->assertOk()
            ->assertJsonPath('data.options.0.price', '30.000')
            ->assertJsonPath('data.booking_rules.min_quantity', 15)
            ->assertJsonPath('data.provider.delivery_zones.1.fee', '7.000');

        $this->getJson("/api/services/{$hidden->id}")->assertNotFound();
        $this->getJson('/api/services/999999')->assertNotFound();
    }

    // ---- Pricing -------------------------------------------------------------

    public function test_quote_is_calculated_on_the_server(): void
    {
        $service = $this->service();

        // 4.500 × 30 guests + 30.000 option + 3.000 delivery = 168.000
        $this->postJson("/api/services/{$service->id}/quote", [
            'guest_count' => 30,
            'options' => ['cake_centerpiece'],
            'delivery_area' => 'abdoun',
            'price' => 1, // ignored: prices are never accepted from the client
            'total' => 1,
        ])
            ->assertOk()
            ->assertJsonPath('data.units', 30)
            ->assertJsonPath('data.base_amount', '135.000')
            ->assertJsonPath('data.options_amount', '30.000')
            ->assertJsonPath('data.delivery_fee', '3.000')
            ->assertJsonPath('data.total', '168.000')
            ->assertJsonPath('data.currency', 'JOD');
    }

    public function test_quote_handles_three_decimal_prices_exactly(): void
    {
        $service = $this->service(['pricing_method' => 'per_item', 'price' => 0.85, 'options' => []], ['min_quantity' => 20, 'max_quantity' => 200]);

        // 0.850 × 33 = 28.050 exactly (no floating point drift) + 7.000
        $this->postJson("/api/services/{$service->id}/quote", ['quantity' => 33, 'delivery_area' => 'Zarqa'])
            ->assertOk()
            ->assertJsonPath('data.base_amount', '28.050')
            ->assertJsonPath('data.total', '35.050');
    }

    public function test_quote_rejects_invalid_choices(): void
    {
        $service = $this->service();
        $url = "/api/services/{$service->id}/quote";

        $this->postJson($url, ['guest_count' => 10, 'delivery_area' => 'Abdoun'])->assertUnprocessable()->assertJsonValidationErrors('guest_count');
        $this->postJson($url, ['guest_count' => 61, 'delivery_area' => 'Abdoun'])->assertUnprocessable()->assertJsonValidationErrors('guest_count');
        $this->postJson($url, ['delivery_area' => 'Abdoun'])->assertUnprocessable()->assertJsonValidationErrors('guest_count');
        $this->postJson($url, ['guest_count' => 30, 'options' => ['free_gold'], 'delivery_area' => 'Abdoun'])->assertUnprocessable()->assertJsonValidationErrors('options');
        $this->postJson($url, ['guest_count' => 30, 'delivery_area' => 'Aqaba'])->assertUnprocessable()->assertJsonValidationErrors('delivery_area');
        // Since 2026-12-04 the area is chosen at Checkout: without it the quote has no delivery fee yet.
        $this->postJson($url, ['guest_count' => 30])->assertOk()->assertJsonPath('data.delivery_fee', '0.000');
    }

    // ---- Availability --------------------------------------------------------

    public function test_dates_inside_advance_notice_are_not_bookable(): void
    {
        $service = $this->service();

        $this->getJson("/api/services/{$service->id}/availability?date=2027-01-04")
            ->assertOk()
            ->assertJsonPath('data.bookable', false)
            ->assertJsonPath('data.reason', 'too_soon')
            ->assertJsonPath('data.earliest_date', '2027-01-05');

        $this->getJson("/api/services/{$service->id}/availability?date=2027-01-01")
            ->assertJsonPath('data.reason', 'past');

        $this->getJson("/api/services/{$service->id}/availability?date=2027-01-05")
            ->assertJsonPath('data.bookable', true);
    }

    public function test_days_without_slots_and_blocked_days_are_not_bookable(): void
    {
        $service = $this->service();

        // 2027-01-08 is a Friday (no slots).
        $this->getJson("/api/services/{$service->id}/availability?date=2027-01-08")->assertJsonPath('data.reason', 'closed');

        BlockedDate::create(['vendor_id' => $this->vendor->id, 'blocked_date' => '2027-01-09', 'reason' => 'Holiday']);
        $this->getJson("/api/services/{$service->id}/availability?date=2027-01-09")->assertJsonPath('data.reason', 'blocked');
    }

    public function test_only_paid_bookings_take_capacity(): void
    {
        $service = $this->service();

        $this->booking($service, '2027-01-09', '10:00:00', 'confirmed');
        $this->booking($service, '2027-01-09', '10:00:00', 'preparing');
        $this->booking($service, '2027-01-09', '16:00:00', 'pending_payment', now()->addMinutes(20)->toDateTimeString()); // unpaid: reserves nothing
        $this->booking($service, '2027-01-09', '16:00:00', 'expired');

        $day = $this->getJson("/api/services/{$service->id}/availability?date=2027-01-09")->assertOk()->json('data');

        $this->assertTrue($day['bookable']);
        $this->assertSame(0, $this->slot($day, '10:00')['remaining']);
        $this->assertFalse($this->slot($day, '10:00')['available']);
        $this->assertSame(0, $this->slot($day, '16:00')['booked']);
        $this->assertSame(1, $this->slot($day, '16:00')['remaining']); // capped by daily limit 3 − 2 = 1
    }

    public function test_daily_and_weekly_limits_are_enforced(): void
    {
        $service = $this->service([], ['daily_limit' => 2, 'weekly_limit' => 3]);

        $this->booking($service, '2027-01-09', '10:00:00');
        $this->booking($service, '2027-01-09', '16:00:00');
        $this->getJson("/api/services/{$service->id}/availability?date=2027-01-09")->assertJsonPath('data.reason', 'daily_limit_reached');

        // Week runs Saturday 2027-01-09 → Friday 2027-01-15.
        $this->booking($service, '2027-01-10', '10:00:00');
        $this->getJson("/api/services/{$service->id}/availability?date=2027-01-11")->assertJsonPath('data.reason', 'weekly_limit_reached');

        // The next week starts fresh.
        $this->getJson("/api/services/{$service->id}/availability?date=2027-01-16")->assertJsonPath('data.bookable', true);
    }

    public function test_month_calendar_lists_every_day(): void
    {
        $service = $this->service();

        $days = $this->getJson("/api/services/{$service->id}/availability/month?month=2027-01")->assertOk()->json('data.days');

        $this->assertCount(31, $days);
        $byDate = collect($days)->keyBy('date');
        $this->assertSame('too_soon', $byDate['2027-01-03']['reason']);
        $this->assertSame('closed', $byDate['2027-01-08']['reason']);
        $this->assertTrue($byDate['2027-01-09']['bookable']);
        $this->assertSame(2, $byDate['2027-01-09']['free_slots']);
    }

    // ---- Packages ------------------------------------------------------------

    public function test_packages_show_genuine_savings_and_hide_unbookable_ones(): void
    {
        $table = $this->service();
        $cake = $this->service(['name' => 'Cake', 'pricing_method' => 'per_item', 'price' => 18]);

        $package = $this->package('Birthday Bliss', [[$table, 30, 4.5, 4.05], [$cake, 3, 18, 16.2]]);
        $hiddenService = $this->service(['name' => 'Old', 'is_active' => false]);
        $this->package('Broken package', [[$hiddenService, 1, 10, 9]]);

        // Original 135 + 54 = 189.000; package 121.500 + 48.600 = 170.100; saving 18.900 (10%)
        $this->getJson('/api/packages')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $package->id)
            ->assertJsonPath('data.0.original_total', '189.000')
            ->assertJsonPath('data.0.price', '170.100')
            ->assertJsonPath('data.0.saving', '18.900')
            ->assertJsonPath('data.0.saving_percent', 10);
    }

    private function package(string $name, array $items): Package
    {
        $package = Package::create(['type' => 'fiesta', 'name' => $name, 'price' => 0]);
        foreach ($items as [$service, $quantity, $original, $agreed]) {
            PackageItem::create([
                'package_id' => $package->id, 'service_id' => $service->id, 'quantity' => $quantity,
                'original_price' => $original, 'agreed_price' => $agreed, 'provider_discount_share' => 50,
            ]);
        }

        return $package;
    }
}
