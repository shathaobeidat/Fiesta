<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BooksServices;
use Tests\TestCase;

/** Customers can save providers to Favorites; the catalog has the new Baby Shower occasion. */
class VendorFavoritesTest extends TestCase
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

    public function test_customer_can_save_and_remove_a_provider(): void
    {
        $customer = $this->makeUser('customer');
        $this->makeService();

        $this->actingAs($customer)->postJson('/api/me/favorites/toggle', ['type' => 'vendor', 'id' => $this->vendor->id])
            ->assertOk()->assertJsonPath('data.favorited', true);

        $this->actingAs($customer)->getJson('/api/me/favorites')
            ->assertOk()
            ->assertJsonPath('meta.vendor_ids', [$this->vendor->id])
            ->assertJsonPath('data.vendors.0.name', 'Maison Lulu')
            ->assertJsonPath('data.vendors.0.services_count', 1)
            ->assertJsonMissingPath('data.vendors.0.email');

        $this->actingAs($customer)->postJson('/api/me/favorites/toggle', ['type' => 'vendor', 'id' => $this->vendor->id])
            ->assertOk()->assertJsonPath('data.favorited', false);

        $this->actingAs($customer)->getJson('/api/me/favorites')->assertJsonPath('meta.vendor_ids', []);
    }

    public function test_only_approved_active_providers_can_be_saved(): void
    {
        $customer = $this->makeUser('customer');

        $pending = $this->makeUser('vendor');
        $pending->forceFill(['vendor_approval_status' => 'pending'])->save();
        $inactive = $this->makeUser('vendor');
        $inactive->forceFill(['is_active' => false])->save();
        $anotherCustomer = $this->makeUser('customer');

        foreach ([$pending, $inactive, $anotherCustomer] as $target) {
            $this->actingAs($customer)->postJson('/api/me/favorites/toggle', ['type' => 'vendor', 'id' => $target->id])->assertNotFound();
        }

        $this->actingAs($customer)->postJson('/api/me/favorites/toggle', ['type' => 'provider', 'id' => $this->vendor->id])
            ->assertUnprocessable()->assertJsonValidationErrors('type');
    }

    public function test_baby_shower_is_an_occasion(): void
    {
        $slugs = collect($this->getJson('/api/event-types')->assertOk()->json('data'))->pluck('slug');

        $this->assertContains('baby-shower', $slugs);
    }
}
