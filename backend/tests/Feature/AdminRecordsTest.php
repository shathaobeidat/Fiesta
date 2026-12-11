<?php

namespace Tests\Feature;

use App\Models\EventType;
use App\Models\FinancialTransaction;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use App\Services\Media\ImageStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BooksServices;
use Tests\TestCase;

/**
 * Admin (2026-12-11): records open on full pages (one record by id), event type images, and
 * "Times booked" on the Services page.
 */
class AdminRecordsTest extends TestCase
{
    use BooksServices;
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBooking();
        Storage::fake(ImageStore::DISK);
        $this->admin = $this->makeUser('admin');
    }

    protected function tearDown(): void
    {
        $this->tearDownBooking();
        parent::tearDown();
    }

    private function img(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('occasion.png', base64_decode(self::PNG));
    }

    public function test_times_booked_counts_only_paid_bookings_that_go_ahead(): void
    {
        $cake = $this->makeService(name: 'Cake');
        $customer = $this->makeUser('customer');
        $this->bookAndPay($customer, $cake);
        $this->bookAndPay($customer, $cake, '2027-01-10');
        $cancelled = $this->bookAndPay($customer, $cake, '2027-01-16');
        $this->actingAs($this->vendor)->postJson("/api/vendor/bookings/{$cancelled->id}/cancel", ['reason' => 'Double booked'])->assertOk();

        // An open Stripe page that is never paid is not a booking at all.
        $this->actingAs($customer)->postJson('/api/cart', $this->bookingLine($cake, '2027-01-17'))->assertCreated();
        $this->actingAs($customer)->postJson('/api/checkout', ['location' => ['lat' => 31.95, 'lng' => 35.91]])->assertCreated();

        $this->assertSame(3, Order::count()); // 3 paid (one later cancelled); the open payment page created no booking
        $this->actingAs($this->admin)->getJson('/api/admin/services')->assertOk()->assertJsonPath('data.0.bookings_count', 2);
        $this->actingAs($this->admin)->getJson("/api/admin/services/{$cake->id}")->assertOk()
            ->assertJsonPath('data.bookings_count', 2)
            ->assertJsonPath('data.name', 'Cake')
            ->assertJsonPath('data.is_bookable', true);
        $this->actingAs($this->admin)->getJson('/api/admin/services/999999')->assertNotFound();
    }

    public function test_single_records_load_for_their_pages_and_only_for_admins(): void
    {
        $order = $this->bookAndPay($this->makeUser('customer'), $this->makeService());
        $order->forceFill(['status' => Order::STATUS_DELIVERED, 'delivered_at' => now()])->save(); // reviews follow a delivered booking
        $review = Review::create(['customer_id' => $order->customer_id, 'service_id' => $order->item->service_id, 'order_item_id' => $order->item->id, 'rating' => 5, 'comment' => 'Lovely']);
        $review->delete(); // a hidden review still opens for the admin
        $payout = FinancialTransaction::where('type', 'vendor_earning')->first();

        $this->actingAs($this->admin)->getJson("/api/admin/reviews/{$review->id}")->assertOk()->assertJsonPath('data.comment', 'Lovely')->assertJsonPath('data.is_hidden', true);
        $this->actingAs($this->admin)->getJson("/api/admin/transactions/{$payout->id}")->assertOk()->assertJsonPath('data.id', $payout->id);
        $this->actingAs($this->admin)->getJson("/api/admin/categories/{$this->category->id}")->assertOk()->assertJsonPath('data.name', 'Sweets');

        $customer = $this->makeUser('customer');
        foreach (["/api/admin/reviews/{$review->id}", "/api/admin/transactions/{$payout->id}", "/api/admin/services/{$order->item->service_id}", "/api/admin/categories/{$this->category->id}"] as $url) {
            $this->actingAs($customer)->getJson($url)->assertForbidden();
        }
    }

    public function test_event_type_images_are_uploaded_replaced_removed_and_shown_on_the_home_page(): void
    {
        $type = EventType::create(['name' => 'QA Occasion', 'slug' => 'qa-occasion']);
        $type->forceFill(['is_active' => true])->save();
        $url = "/api/admin/event-types/{$type->id}/image";

        $first = $this->actingAs($this->admin)->post($url, ['image' => $this->img()], ['Accept' => 'application/json'])->assertOk()->json('data.image_url');
        $path = $type->fresh()->getRawOriginal('image_url');
        $this->assertStringStartsWith("event-types/{$type->id}/", $path);
        $this->assertSame('/storage/'.$path, $first);
        Storage::disk('public')->assertExists($path);

        // The admin table and the public list (home page) both read it.
        $this->assertSame($first, collect($this->actingAs($this->admin)->getJson('/api/admin/event-types?search=QA')->json('data'))->firstWhere('id', $type->id)['image_url']);
        $this->actingAs($this->admin)->getJson("/api/admin/event-types/{$type->id}")->assertJsonPath('data.image_url', $first);
        $this->assertSame($first, collect($this->getJson('/api/event-types')->json('data'))->firstWhere('slug', 'qa-occasion')['image_url']);

        // Replace deletes the old file; remove clears it (the home page then shows its fallback).
        $this->actingAs($this->admin)->post($url, ['image' => $this->img()], ['Accept' => 'application/json'])->assertOk();
        $new = $type->fresh()->getRawOriginal('image_url');
        Storage::disk('public')->assertMissing($path);
        $this->actingAs($this->admin)->deleteJson($url)->assertOk()->assertJsonPath('data.image_url', null);
        Storage::disk('public')->assertMissing($new);
        $this->assertNull(collect($this->getJson('/api/event-types')->json('data'))->firstWhere('slug', 'qa-occasion')['image_url']);

        // Validation and permissions.
        $this->actingAs($this->admin)->post($url, ['image' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->actingAs($this->makeUser('customer'))->post($url, ['image' => $this->img()], ['Accept' => 'application/json'])->assertForbidden();
        $this->actingAs($this->admin)->post('/api/admin/event-types/999999/image', ['image' => $this->img()], ['Accept' => 'application/json'])->assertNotFound();

        // Editing the name keeps the image and the links.
        $this->actingAs($this->admin)->post($url, ['image' => $this->img()], ['Accept' => 'application/json'])->assertOk();
        $this->actingAs($this->admin)->putJson("/api/admin/event-types/{$type->id}", ['name' => 'QA Occasions'])->assertOk()
            ->assertJsonPath('data.name', 'QA Occasions')->assertJsonPath('data.image_url', $type->fresh()->image_url);
    }

    // ---- Paying a vendor (2026-12-11): an available earning → a recorded transfer ----------------

    public function test_an_available_earning_is_paid_out_once_with_its_transfer_reference(): void
    {
        $order = $this->bookAndPay($this->makeUser('customer'), $this->makeService(price: 50));
        $earning = FinancialTransaction::where('order_id', $order->id)->where('type', 'vendor_earning')->sole();
        $url = "/api/admin/transactions/{$earning->id}/pay-out";
        $transfer = ['payment_method' => 'Bank transfer', 'transaction_reference' => 'TRX-1001', 'paid_at' => '2027-01-02', 'confirm_transfer_completed' => true];

        // Pending: the service is not delivered yet, so nothing can be paid out.
        $this->actingAs($this->admin)->postJson($url, $transfer)->assertUnprocessable()->assertJsonValidationErrors('status');

        // Delivered → the earning becomes available.
        $this->actingAs($this->vendor)->patchJson("/api/vendor/bookings/{$order->id}/status", ['status' => 'prepare'])->assertOk();
        $this->actingAs($this->vendor)->patchJson("/api/vendor/bookings/{$order->id}/status", ['status' => 'ready'])->assertOk();
        \Carbon\CarbonImmutable::setTestNow(\Carbon\CarbonImmutable::parse('2027-01-09 12:00', 'Asia/Amman'));
        $this->actingAs($this->vendor)->patchJson("/api/vendor/bookings/{$order->id}/status", ['status' => 'delivered'])->assertOk();
        $this->assertSame('available', $earning->fresh()->status);

        // The transfer must be confirmed and carry its details.
        $this->actingAs($this->admin)->postJson($url, ['payment_method' => 'Bank transfer'])->assertUnprocessable()
            ->assertJsonValidationErrors(['transaction_reference', 'paid_at', 'confirm_transfer_completed']);

        $this->actingAs($this->admin)->postJson($url, array_merge($transfer, ['paid_at' => '2027-01-09']))->assertCreated()
            ->assertJsonPath('data.type', 'vendor_payout')->assertJsonPath('data.status', 'paid');
        $payout = FinancialTransaction::where('type', 'vendor_payout')->sole();
        $this->assertSame($order->id, $payout->order_id);
        $this->assertSame($this->vendor->id, $payout->vendor_id);
        $this->assertSame($earning->amount, $payout->amount);
        $this->assertSame('TRX-1001', $payout->transaction_reference);
        $this->assertSame('paid', $earning->fresh()->status);

        // Never twice, and a reference can't be reused.
        $this->actingAs($this->admin)->postJson($url, $transfer)
            ->assertUnprocessable()->assertJsonValidationErrors('transaction_reference'); // TRX-1001 is already recorded
        $this->actingAs($this->admin)->postJson($url, array_merge($transfer, ['transaction_reference' => 'TRX-1002']))
            ->assertUnprocessable()->assertJsonValidationErrors('status');               // already paid out
        $this->assertSame(1, FinancialTransaction::where('type', 'vendor_payout')->count());

        // Finance totals and the provider's Earnings page both see the transfer.
        $this->actingAs($this->admin)->getJson('/api/admin/transactions')->assertJsonPath('totals.vendor_payout', number_format((float) $earning->amount, 2, '.', ''));
        $this->actingAs($this->vendor)->getJson('/api/vendor/earnings')->assertOk()
            ->assertJsonPath('data.totals.available', '0.000')
            ->assertJsonPath('data.totals.paid_out', $payout->amount)
            ->assertJsonPath('data.payouts.0.reference', 'TRX-1001');
        $this->actingAs($this->vendor)->getJson('/api/vendor/earnings?status=paid')->assertOk()->assertJsonPath('data.ledger.0.status', 'paid');

        // Only admins, and only earnings.
        $this->actingAs($this->vendor)->postJson($url, $transfer)->assertForbidden();
        $commission = FinancialTransaction::where('order_id', $order->id)->where('type', 'platform_commission')->sole();
        $this->actingAs($this->admin)->postJson("/api/admin/transactions/{$commission->id}/pay-out", $transfer)->assertStatus(422);
    }
}
