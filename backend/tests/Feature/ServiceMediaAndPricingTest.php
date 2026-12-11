<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\EventType;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use App\Services\Media\ImageStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BooksServices;
use Tests\TestCase;

/**
 * Provider services (2026-12-11): uploaded photos, delivery = the area fee only, photography
 * booked by the hour, and the removed "pricing unit" / "length of the service" fields.
 * The provider's area fee for Abdoun is 3 JOD (see BooksServices).
 */
class ServiceMediaAndPricingTest extends TestCase
{
    use BooksServices;
    use RefreshDatabase;

    private User $rival;
    private Service $cake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBooking();
        Storage::fake(ImageStore::DISK);
        $this->rival = $this->makeUser('vendor', ['business_name' => 'Rival Sweets']);
        $this->cake = $this->makeService(null, 'Celebration Cake');
    }

    protected function tearDown(): void
    {
        $this->tearDownBooking();
        parent::tearDown();
    }

    // Tiny real images (the test machine has no GD to draw them).
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
    private const GIF = 'R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==';

    private function img(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(self::PNG));
    }

    private function upload(Service $service, array $files, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->vendor)->post("/api/vendor/services/{$service->id}/images", ['images' => $files], ['Accept' => 'application/json']);
    }

    // ---- Photos (services.images: stored paths, the first is primary) ---------------

    private function paths(): array
    {
        return $this->cake->fresh()->imagePaths();
    }

    public function test_a_provider_uploads_photos_with_unique_names_and_the_first_becomes_primary(): void
    {
        $res = $this->upload($this->cake, [$this->img('cake.jpg'), $this->img('cake.png')])
            ->assertCreated()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.is_primary', true)
            ->assertJsonPath('data.1.is_primary', false);

        $paths = $this->paths();
        $this->assertCount(2, $paths);
        foreach ($paths as $p) {
            $this->assertStringStartsWith("services/{$this->cake->id}/", $p);
            $this->assertStringNotContainsString('cake', basename($p)); // never the uploaded name
            Storage::disk('public')->assertExists($p);
        }
        $this->assertSame($paths[0], $res->json('data.0.path'));
        $this->assertSame('/storage/'.$paths[0], $res->json('data.0.url'));

        // The public site shows the uploaded photos, primary first.
        $this->getJson("/api/services/{$this->cake->id}")->assertOk()
            ->assertJsonPath('data.images.0', '/storage/'.$paths[0])
            ->assertJsonCount(2, 'data.images');
        $this->getJson('/api/services')->assertOk()->assertJsonPath('data.0.image', '/storage/'.$paths[0]);
    }

    public function test_photos_are_validated_by_type_size_and_count(): void
    {
        $this->upload($this->cake, [UploadedFile::fake()->create('menu.pdf', 100, 'application/pdf')])
            ->assertUnprocessable()->assertJsonValidationErrors('images.0');
        $this->upload($this->cake, [$this->img('huge.jpg')->size(6000)])
            ->assertUnprocessable()->assertJsonValidationErrors('images.0');
        $this->upload($this->cake, [UploadedFile::fake()->createWithContent('anim.gif', base64_decode(self::GIF))])
            ->assertUnprocessable()->assertJsonValidationErrors('images.0');
        $this->upload($this->cake, [])->assertUnprocessable()->assertJsonValidationErrors('images');

        // Ten at most per service, counting the ones already there.
        $this->upload($this->cake, array_map(fn ($i) => $this->img("p{$i}.jpg"), range(1, 9)))->assertCreated();
        $this->upload($this->cake, [$this->img('a.jpg'), $this->img('b.jpg')])
            ->assertUnprocessable()->assertJsonValidationErrors('images');
        $this->assertCount(9, $this->paths());
        $this->assertCount(9, Storage::disk('public')->allFiles("services/{$this->cake->id}"));
    }

    public function test_primary_replace_and_remove_keep_files_and_list_in_step(): void
    {
        $this->upload($this->cake, [$this->img('a.jpg'), $this->img('b.jpg'), $this->img('c.jpg')])->assertCreated();
        [$a, $b, $c] = $this->paths();
        $base = "/api/vendor/services/{$this->cake->id}/images";

        // Choose another primary photo: it moves to the front and leads everywhere.
        $this->actingAs($this->vendor)->patchJson("{$base}/primary", ['path' => $b])->assertOk()
            ->assertJsonPath('data.0.path', $b)->assertJsonPath('data.0.is_primary', true)->assertJsonPath('data.1.is_primary', false);
        $this->assertSame([$b, $a, $c], $this->paths());
        $this->getJson("/api/services/{$this->cake->id}")->assertJsonPath('data.images.0', '/storage/'.$b);

        // Replace keeps the place (still primary); the old file is deleted.
        $this->actingAs($this->vendor)->post("{$base}/replace", ['path' => $b, 'image' => $this->img('new.webp')], ['Accept' => 'application/json'])->assertOk();
        $new = $this->paths()[0];
        $this->assertNotSame($b, $new);
        $this->assertSame([$new, $a, $c], $this->paths());
        Storage::disk('public')->assertMissing($b);
        Storage::disk('public')->assertExists($new);

        // Removing the primary photo deletes its file and the next one becomes primary.
        $this->actingAs($this->vendor)->deleteJson($base, ['path' => $new])->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.path', $a)->assertJsonPath('data.0.is_primary', true);
        Storage::disk('public')->assertMissing($new);
        $this->assertSame([$a, $c], $this->paths());
        Storage::disk('public')->assertExists($c);

        // A path that isn't one of this service's photos is refused (the old one, or made up).
        $this->actingAs($this->vendor)->deleteJson($base, ['path' => $b])->assertNotFound();
        $this->actingAs($this->vendor)->patchJson("{$base}/primary", ['path' => 'services/999/x.jpg'])->assertNotFound();
        $this->actingAs($this->vendor)->deleteJson($base, [])->assertUnprocessable()->assertJsonValidationErrors('path');
    }

    public function test_only_the_owner_can_manage_a_services_photos(): void
    {
        $this->upload($this->cake, [$this->img('a.jpg')])->assertCreated();
        [$path] = $this->paths();
        $base = "/api/vendor/services/{$this->cake->id}/images";

        $this->upload($this->cake, [$this->img('x.jpg')], $this->rival)->assertNotFound();
        $this->actingAs($this->rival)->deleteJson($base, ['path' => $path])->assertNotFound();
        $this->actingAs($this->rival)->patchJson("{$base}/primary", ['path' => $path])->assertNotFound();
        $this->actingAs($this->makeUser('customer'))->deleteJson($base, ['path' => $path])->assertForbidden();

        // A photo of another service cannot be reached through one's own service either.
        $own = $this->makeService(null, 'Second Cake');
        $this->actingAs($this->vendor)->deleteJson("/api/vendor/services/{$own->id}/images", ['path' => $path])->assertNotFound();

        Storage::disk('public')->assertExists($path);
        $this->assertSame([$path], $this->paths());
    }

    // ---- Delivery -------------------------------------------------------------------

    public function test_delivery_is_only_the_area_fee_and_a_service_fee_is_not_accepted(): void
    {
        $birthday = EventType::firstOrCreate(['slug' => 'birthday'], ['name' => 'Birthday']);
        $res = $this->actingAs($this->vendor)->postJson('/api/vendor/services', [
            'category_id' => $this->category->id, 'name' => 'Mini Dessert Box', 'price' => '12.500', 'pricing_method' => 'fixed',
            'event_type_ids' => [$birthday->id], 'min_quantity' => 1, 'max_quantity' => 5, 'delivery_fee' => 7,
        ])->assertCreated();
        $this->assertArrayNotHasKey('delivery_fee', $res->json('data'));
        $this->assertArrayNotHasKey('delivery_fee', $this->getJson("/api/services/{$this->cake->id}")->json('data'));

        // Area fee 3 for Abdoun; nothing before an area is chosen.
        $this->postJson("/api/services/{$this->cake->id}/quote", ['delivery_area' => 'Abdoun'])->assertOk()
            ->assertJsonPath('data.delivery_fee', '3.000')->assertJsonPath('data.total', '53.000');
        $this->postJson("/api/services/{$this->cake->id}/quote", [])->assertOk()
            ->assertJsonPath('data.delivery_fee', '0.000')->assertJsonPath('data.total', '50.000');
        $this->assertSame('3.000', $this->bookAndPay($this->makeUser('customer'), $this->cake)->delivery_fee);
    }

    // ---- Photography by the hour ----------------------------------------------------------

    private function photography(float $rate = 62.5, int $max = 4): Service
    {
        $category = Category::firstOrNew(['slug' => 'photography'], ['name' => 'Photography']);
        $category->is_active = true;
        $category->save();

        $service = new Service(['vendor_id' => $this->vendor->id, 'category_id' => $category->id, 'name' => 'Celebration Photo Package', 'price' => $rate, 'pricing_method' => 'duration']);
        $service->is_active = true;
        $service->save();
        $service->forceFill([
            'min_quantity' => 1, 'max_quantity' => $max, 'advance_notice_days' => 1,
            'daily_limit' => 2,
        ])->save();

        return $service;
    }

    public function test_photography_is_priced_by_hours_and_validated(): void
    {
        $photo = $this->photography();
        $this->getJson("/api/services/{$photo->id}")->assertOk()->assertJsonPath('data.hourly', true)->assertJsonPath('data.pricing_method', 'duration');
        $this->getJson("/api/services/{$this->cake->id}")->assertJsonPath('data.hourly', false);

        // 3 hours × 62.5 = 187.5, plus the area fee 3.
        $this->postJson("/api/services/{$photo->id}/quote", ['quantity' => 3, 'delivery_area' => 'Abdoun'])->assertOk()
            ->assertJsonPath('data.units', 3)
            ->assertJsonPath('data.base_amount', '187.500')
            ->assertJsonPath('data.total', '190.500');
        $this->postJson("/api/services/{$photo->id}/quote", ['quantity' => 0])->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->postJson("/api/services/{$photo->id}/quote", [])->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->postJson("/api/services/{$photo->id}/quote", ['quantity' => 5])->assertUnprocessable()->assertJsonValidationErrors('quantity');
    }

    public function test_booked_hours_are_stored_and_set_the_end_time(): void
    {
        $photo = $this->photography();
        $customer = $this->makeUser('customer');
        $this->actingAs($customer)->postJson('/api/cart', ['quantity' => 3] + $this->bookingLine($photo))->assertCreated();
        $group = $this->actingAs($customer)->postJson('/api/checkout', ['location' => ['lat' => 31.95, 'lng' => 35.91]])->assertCreated()->json('data.checkout_group');
        $this->payLatestSession();

        $order = Order::with('item')->where('checkout_group', $group)->sole();
        $this->assertSame(3, $order->item->quantity);
        $this->assertSame('duration', $order->item->pricing_method_snapshot);
        $this->assertSame('16:00', substr($order->item->start_time, 0, 5));
        $this->assertSame('19:00', substr($order->item->end_time, 0, 5));
        $this->assertSame('187.500', $order->subtotal);

        // The customer and the provider see the hours.
        $this->actingAs($customer)->getJson("/api/me/bookings/{$order->id}")->assertOk()->assertJsonPath('data.quantity', 3);
        $this->actingAs($this->vendor)->getJson("/api/vendor/bookings/{$order->id}")->assertOk()->assertJsonPath('data.quantity', 3);
    }

    public function test_hours_cannot_run_past_closing_time(): void
    {
        $photo = $this->photography(max: 6); // the rule allows 6 hours, but 21:00 + 3 h is past 23:00
        $customer = $this->makeUser('customer');
        $added = $this->actingAs($customer)->postJson('/api/cart', ['quantity' => 3, 'start_time' => '21:00'] + $this->bookingLine($photo));
        if ($added->status() === 201) {
            $this->actingAs($customer)->postJson('/api/checkout', ['location' => ['lat' => 31.95, 'lng' => 35.91]])
                ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        } else {
            $added->assertUnprocessable()->assertJsonValidationErrors('quantity');
        }
        $this->assertSame(0, Order::count());
    }

    public function test_a_photography_service_is_always_saved_as_hourly_and_removed_fields_are_ignored(): void
    {
        $photography = Category::firstOrNew(['slug' => 'photography'], ['name' => 'Photography']);
        $photography->is_active = true;
        $photography->save();
        $birthday = EventType::firstOrCreate(['slug' => 'birthday'], ['name' => 'Birthday']);

        $res = $this->actingAs($this->vendor)->postJson('/api/vendor/services', [
            'category_id' => $photography->id, 'name' => 'Studio Session', 'price' => '40', 'pricing_method' => 'per_person',
            'event_type_ids' => [$birthday->id], 'min_quantity' => 1, 'max_quantity' => 4,
            'pricing_unit' => 'per session', 'duration_minutes' => 120, 'images' => ['https://example.com/a.jpg'],
        ])->assertCreated()->assertJsonPath('data.pricing_method', 'duration');

        $this->assertArrayNotHasKey('pricing_unit', $res->json('data'));
        $this->assertArrayNotHasKey('duration_minutes', $res->json('data'));
        $this->assertSame([], $res->json('data.images')); // photo links are no longer accepted
        $this->assertSame([], Service::find($res->json('data.id'))->imagePaths());
        $this->assertArrayNotHasKey('pricing_unit', $this->getJson('/api/services')->json('data.0'));
    }
}
