<?php

namespace Tests\Feature;

use App\Models\Package;
use App\Services\Booking\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BooksServices;
use Tests\TestCase;

/**
 * Packages before checkout: preview (times + prices), adding to the bag as ONE line,
 * no editing in the bag, and protection against changed prices and provider limits.
 */
class PackageCartTest extends TestCase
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

    public function test_commission_formula_matches_the_approved_plan_example(): void
    {
        // 400 JOD original, 60 JOD discount of which the provider carries 30, 12% commission → Fiesta keeps 18.
        $this->assertSame(18000, app(PricingService::class)->commissionFils(400000, 60000, 30000, 12));
        // No discount: plain commission.
        $this->assertSame(48000, app(PricingService::class)->commissionFils(400000, 0, 0, 12));
    }

    public function test_every_service_of_the_package_starts_at_the_event_time(): void
    {
        $cake = $this->makeService(name: 'Cake', price: 50);
        $balloons = $this->makeService(name: 'Balloons', price: 20);
        $photographerVendor = $this->makeUser('vendor', ['delivery_zones' => [['area' => 'Abdoun', 'area_ar' => 'عبدون', 'fee' => 5]]]);
        $photos = $this->makeService($photographerVendor, 'Photos', 100, 1);
        $package = $this->makePackage([[$cake, 2, 45, 50], [$balloons, 1, 18, 50], [$photos, 1, 90, 50]]);

        $response = $this->postJson("/api/packages/{$package->id}/schedule", $this->packageChoices())->assertOk();

        $response->assertJsonPath('data.services.0.start_time', '18:00')
            ->assertJsonPath('data.services.1.start_time', '18:00')
            ->assertJsonPath('data.services.2.start_time', '18:00')
            // Delivery: once per provider (cake carries Maison Lulu's 3 JOD, balloons nothing, photos 5 JOD).
            ->assertJsonPath('data.services.0.delivery_fee', '3.000')
            ->assertJsonPath('data.services.1.delivery_fee', '0.000')
            ->assertJsonPath('data.services.2.delivery_fee', '5.000')
            // 100 + 20 + 100 = 220 original, 10 + 2 + 10 = 22 discount, 198 package price, 8 delivery.
            ->assertJsonPath('data.totals.original_total', '220.000')
            ->assertJsonPath('data.totals.discount', '22.000')
            ->assertJsonPath('data.totals.package_price', '198.000')
            ->assertJsonPath('data.totals.delivery_fees', '8.000')
            ->assertJsonPath('data.totals.total', '206.000');
    }

    public function test_an_event_time_outside_working_hours_or_a_blocked_day_blocks_the_package(): void
    {
        $cake = $this->makeService(name: 'Cake');
        $package = $this->makePackage([[$cake, 1, 45, 50]]);

        // Working hours are 10:00–23:00: 09:00 and 23:00 are outside, 10:00 is fine.
        foreach (['09:00', '23:00'] as $time) {
            $this->postJson("/api/packages/{$package->id}/schedule", $this->packageChoices(['event_time' => $time]))
                ->assertUnprocessable()->assertJsonValidationErrors('event_time');
        }
        $this->postJson("/api/packages/{$package->id}/schedule", $this->packageChoices(['event_time' => '10:00']))->assertOk();

        // The provider blocks the 9th of every month: the package can't be booked on 2027-01-09.
        \App\Models\BlockedDate::create(['vendor_id' => $this->vendor->id, 'blocked_date' => '2027-01-09', 'repeat_monthly' => true]);
        $this->postJson("/api/packages/{$package->id}/schedule", $this->packageChoices())
            ->assertUnprocessable()->assertJsonValidationErrors('event_time')->assertSee('Cake');
        $this->actingAs($this->makeUser('customer'))
            ->postJson('/api/cart/packages', $this->packageChoices(['package_id' => $package->id]))
            ->assertUnprocessable();
    }

    public function test_provider_limits_count_every_service_of_the_package(): void
    {
        $this->vendor->forceFill(['max_daily_bookings' => 1])->save();
        $package = $this->makePackage([[$this->makeService(name: 'Cake'), 1, 45, 50], [$this->makeService(name: 'Box'), 1, 45, 50]]);

        $this->postJson("/api/packages/{$package->id}/schedule", $this->packageChoices())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('event_time')
            ->assertSee('Box');
    }

    public function test_package_is_one_bag_line_that_cannot_be_edited(): void
    {
        $customer = $this->makeUser('customer');
        $package = $this->makePackage([[$this->makeService(name: 'Cake'), 2, 45, 50], [$this->makeService(name: 'Box', price: 20), 1, 18, 50]]);

        $id = $this->actingAs($customer)
            ->postJson('/api/cart/packages', $this->packageChoices(['package_id' => $package->id, 'notes' => 'Pastel pink']))
            ->assertCreated()
            ->assertJsonPath('data.type', 'package')
            ->json('data.id');

        $this->actingAs($customer)->getJson('/api/cart')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.package.name', 'Birthday Bliss')
            ->assertJsonPath('data.0.available', true)
            ->assertJsonCount(2, 'data.0.services')
            ->assertJsonPath('data.0.total', '111.000') // 90 + 18 + 3 delivery
            ->assertJsonPath('meta.total', '111.000');

        // Editing a package in the bag is refused; removing deletes the whole package.
        $this->actingAs($customer)->patchJson("/api/cart/{$id}", $this->bookingLine($package->items->first()->service))
            ->assertUnprocessable();
        $this->actingAs($customer)->deleteJson("/api/cart/{$id}")->assertOk();
        $this->actingAs($customer)->getJson('/api/cart')->assertJsonCount(0, 'data');
    }

    public function test_changed_service_price_hides_the_package_and_blocks_the_bag_line(): void
    {
        $customer = $this->makeUser('customer');
        $cake = $this->makeService(name: 'Cake');
        $package = $this->makePackage([[$cake, 1, 45, 50]]);

        $this->actingAs($customer)->postJson('/api/cart/packages', $this->packageChoices(['package_id' => $package->id]))->assertCreated();
        $this->getJson('/api/packages')->assertJsonCount(1, 'data');

        $cake->forceFill(['price' => 55])->save(); // the provider raised the price

        $this->getJson('/api/packages')->assertJsonCount(0, 'data');
        $this->getJson("/api/packages/{$package->id}")->assertNotFound();
        $this->actingAs($customer)->getJson('/api/cart')
            ->assertJsonPath('data.0.available', false)
            ->assertJsonPath('meta.payable_count', 0);
        $this->actingAs($customer)->postJson('/api/checkout', ['location' => ['lat' => 31.95, 'lng' => 35.91]])->assertUnprocessable();
    }

    public function test_only_curated_packages_can_be_added_from_the_packages_page(): void
    {
        $customer = $this->makeUser('customer');
        $ai = $this->makePackage([[$this->makeService(), 1, 50, 0]], 'My AI package');
        $ai->forceFill(['type' => Package::TYPE_AI, 'customer_id' => $customer->id, 'level' => 'basic'])->save();

        $this->actingAs($customer)->postJson('/api/cart/packages', $this->packageChoices(['package_id' => $ai->id]))->assertNotFound();
        $this->actingAs($customer)->postJson('/api/cart/packages', $this->packageChoices(['package_id' => 999]))->assertNotFound();
        // Prices are never accepted from the browser.
        $this->actingAs($customer)->postJson('/api/cart/packages', $this->packageChoices(['package_id' => $ai->id, 'total' => 1]))->assertNotFound();
    }
}
