<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Review;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Security and business-rule checks for the admin dashboard.
 * Runs against the separate "fiesta_testing" database (see phpunit.xml).
 */
class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, array $attributes = []): User
    {
        $user = new User(array_merge([
            'name' => ucfirst($role).' User',
            'email' => $role.uniqid().'@example.test',
            'password' => 'Secret123',
        ], $attributes));
        $user->role = $role;
        $user->is_active = $attributes['is_active'] ?? true;
        $user->vendor_approval_status = $role === 'vendor' ? ($attributes['vendor_approval_status'] ?? 'approved') : null;
        $user->save();

        return $user;
    }

    public function test_guests_are_refused_by_admin_api_and_pages(): void
    {
        $this->getJson('/api/admin/me')->assertUnauthorized();
        $this->getJson('/api/admin/customers')->assertUnauthorized();
        // Old Laravel admin URLs forward to the React admin, whose data needs an admin session (checked above).
        $this->get('/admin/dashboard')->assertRedirect(config('fiesta.frontend_url').'/admin/dashboard');
        $this->getJson('/api/admin/services')->assertUnauthorized();
    }

    public function test_customers_and_vendors_are_refused_by_admin_api_and_pages(): void
    {
        foreach (['customer', 'vendor'] as $role) {
            $user = $this->user($role);

            $this->actingAs($user)->getJson('/api/admin/dashboard')->assertForbidden();
            $this->actingAs($user)->patchJson('/api/admin/customers/'.$user->id.'/status', ['is_active' => false])->assertForbidden();
            $this->actingAs($user)->getJson('/api/admin/services')->assertForbidden();
            $this->actingAs($user)->getJson('/api/admin/transactions?type=customer_payment')->assertForbidden();
        }
    }

    public function test_a_disabled_admin_is_refused(): void
    {
        $admin = $this->user('admin', ['is_active' => false]);

        $this->actingAs($admin)->getJson('/api/admin/me')->assertForbidden();
    }

    public function test_only_active_admins_can_sign_in(): void
    {
        $this->user('customer', ['email' => 'c@example.test']);
        $this->user('admin', ['email' => 'off@example.test', 'is_active' => false]);
        $this->user('admin', ['email' => 'on@example.test']);
        $this->withHeader('Referer', 'http://localhost/admin/login'); // same-origin, as the login page sends

        $this->postJson('/api/admin/login', ['email' => 'c@example.test', 'password' => 'Secret123'])->assertStatus(422);
        $this->postJson('/api/admin/login', ['email' => 'off@example.test', 'password' => 'Secret123'])->assertStatus(422);
        $this->postJson('/api/admin/login', ['email' => 'on@example.test', 'password' => 'wrong'])->assertStatus(422);
        $this->postJson('/api/admin/login', ['email' => 'on@example.test', 'password' => 'Secret123'])->assertOk();
    }

    public function test_admin_can_use_the_api(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->getJson('/api/admin/dashboard')->assertOk()->assertJsonPath('data.cards.paid_sales.amount', '0.00');
    }

    public function test_paid_sales_count_each_checkout_once(): void
    {
        $admin = $this->user('admin');
        $customer = $this->user('customer');
        $vendorA = $this->user('vendor');
        $vendorB = $this->user('vendor');

        // One checkout = two bookings (one per provider) sharing a checkout_group.
        $orders = [];
        foreach ([[$vendorA, 100], [$vendorB, 200]] as $i => [$vendor, $amount]) {
            $orders[] = $this->booking($customer, $vendor, $amount, 'group-1', 'T-1-'.$i, 'preparing');
        }

        $this->actingAs($admin)->getJson('/api/admin/dashboard?range=7d')
            ->assertOk()
            ->assertJsonPath('data.cards.paid_sales.amount', '300.00')
            ->assertJsonPath('data.cards.paid_sales.checkouts', 1)
            ->assertJsonPath('data.cards.orders_needing_follow_up', 2);

        // The services and payments lists answer with real data.
        $this->actingAs($admin)->getJson('/api/admin/services')->assertOk()->assertJsonStructure(['data', 'meta' => ['total']]);
        $this->actingAs($admin)->getJson('/api/admin/transactions?type=customer_payment')->assertOk();
        $this->actingAs($admin)->getJson('/api/admin/me')->assertOk()->assertJsonPath('meta.orders_needing_follow_up', 2);

        // The orders list and the order drawer work with bookings.
        $this->actingAs($admin)->getJson('/api/admin/orders?fulfillment_status=preparing')->assertOk()->assertJsonCount(2, 'data');
        $this->actingAs($admin)->getJson("/api/admin/orders/{$orders[0]->id}")
            ->assertOk()
            ->assertJsonPath('data.suborders.0.reference', 'T-1-0')
            ->assertJsonPath('data.same_checkout.0.reference', 'T-1-1');
        $this->actingAs($admin)->getJson("/api/admin/customers/{$customer->id}")->assertOk()->assertJsonPath('summary.paid_checkouts', 2);
    }

    public function test_admin_cannot_change_roles_through_profile_or_customer_endpoints(): void
    {
        $admin = $this->user('admin');
        $customer = $this->user('customer');

        $this->actingAs($admin)->putJson('/api/admin/profile', [
            'name' => 'New Name', 'email' => $admin->email, 'role' => 'customer',
        ])->assertOk();
        $this->assertSame('admin', $admin->fresh()->role);

        $this->actingAs($admin)->patchJson("/api/admin/customers/{$customer->id}/status", [
            'is_active' => false, 'role' => 'admin',
        ])->assertOk();
        $this->assertSame('customer', $customer->fresh()->role);
        $this->assertFalse($customer->fresh()->is_active);
    }

    public function test_vendor_actions_only_apply_to_vendor_accounts(): void
    {
        $admin = $this->user('admin');
        $customer = $this->user('customer');

        $this->actingAs($admin)->patchJson("/api/admin/vendors/{$customer->id}/approval", ['approval_status' => 'approved'])->assertNotFound();
    }

    public function test_review_requires_a_completed_purchase_by_the_same_customer(): void
    {
        $customer = $this->user('customer');
        $other = $this->user('customer');
        $vendor = $this->user('vendor');
        $category = new Category(['name' => 'Catering']);
        $category->save();
        $service = Service::create(['vendor_id' => $vendor->id, 'category_id' => $category->id, 'name' => 'Buffet', 'price' => 10, 'pricing_unit' => 'per guest']);

        $order = $this->booking($customer, $vendor, 10, 'group-r', 'R-1', 'preparing');
        $item = OrderItem::create(['order_id' => $order->id, 'service_id' => $service->id, 'service_name_snapshot' => 'Buffet', 'quantity' => 1, 'event_date' => now()->addWeek(), 'start_time' => '16:00:00', 'unit_price_snapshot' => 10, 'total_price_snapshot' => 10]);

        // Not completed yet -> refused.
        $this->assertReviewRefused(['order_item_id' => $item->id, 'customer_id' => $customer->id, 'service_id' => $service->id, 'rating' => 5]);

        $order->forceFill(['status' => Order::STATUS_COMPLETED, 'completed_at' => now()])->save();

        // Another customer -> refused.
        $this->assertReviewRefused(['order_item_id' => $item->id, 'customer_id' => $other->id, 'service_id' => $service->id, 'rating' => 5]);

        // The buyer, after completion -> allowed.
        $review = Review::create(['order_item_id' => $item->id, 'customer_id' => $customer->id, 'service_id' => $service->id, 'rating' => 5]);
        $this->assertNotNull($review->id);
    }

    /** A paid booking in the current format (one order = one service from one provider). */
    private function booking(User $customer, User $vendor, float $amount, string $group, string $reference, string $status): Order
    {
        $order = new Order(['customer_id' => $customer->id, 'delivery_area' => 'Abdoun']);
        $order->forceFill([
            'order_reference' => $reference, 'checkout_group' => $group, 'vendor_id' => $vendor->id,
            'subtotal' => $amount, 'total_amount' => $amount, 'status' => $status, 'payment_status' => 'paid', 'paid_at' => now(),
        ])->save();

        return $order;
    }

    private function assertReviewRefused(array $attributes): void
    {
        try {
            Review::create($attributes);
            $this->fail('The review should have been refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('order_item_id', $e->errors());
        }
    }
}
