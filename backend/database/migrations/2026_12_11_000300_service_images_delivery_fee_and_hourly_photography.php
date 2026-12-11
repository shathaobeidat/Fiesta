<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Provider services (approved 2026-12-11):
 *  - Photos are files the provider uploads (storage/app/public/services/{service}), one row each
 *    in service_images with its metadata and a primary flag. Existing photo links are kept as rows
 *    (path = the link) so nothing disappears.
 *  - "Pricing unit" and "Length of the service" are removed: prices are shown with the pricing
 *    method's own unit (per guest, per hour...).
 *  - delivery_fee: the service's own delivery fee (0 = free), added to the area's delivery fee.
 *  - Photography is booked by the hour: a photography service priced another way becomes hourly.
 *    Approved conversion: the whole-event price covers up to 4 hours, so the hourly rate is
 *    price ÷ 4, bookable for 1 to 4 hours (4 hours cost the same as before).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained('services');
            $table->string('path', 1000);                 // file path on the public disk, or a full https link (older photos)
            $table->string('original_name')->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedInteger('size')->nullable();  // bytes
            $table->boolean('is_primary')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['service_id', 'is_primary', 'sort_order']);
        });

        $now = now();
        foreach (DB::table('services')->whereNotNull('images')->get(['id', 'images']) as $service) {
            foreach (array_values(json_decode((string) $service->images, true) ?: []) as $i => $url) {
                DB::table('service_images')->insert([
                    'service_id' => $service->id, 'path' => $url, 'is_primary' => $i === 0, 'sort_order' => $i,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        Schema::table('services', function (Blueprint $table) {
            $table->decimal('delivery_fee', 10, 3)->default(0)->after('price');
        });
        DB::statement('ALTER TABLE services ADD CONSTRAINT chk_service_delivery_fee CHECK (delivery_fee >= 0)');

        $photography = DB::table('categories')->where('slug', 'photography')->value('id');
        if ($photography) {
            foreach (DB::table('services')->where('category_id', $photography)->where('pricing_method', '!=', 'duration')->get(['id', 'price']) as $service) {
                DB::table('services')->where('id', $service->id)->update([
                    'pricing_method' => 'duration',
                    'price' => round((float) $service->price / 4, 3),
                    'updated_at' => $now,
                ]);
                DB::table('service_rules')->where('service_id', $service->id)->update(['min_quantity' => 1, 'max_quantity' => 4, 'updated_at' => $now]);
                // Packages and carts keep the same total: 1 whole event becomes 4 hours at the hourly rate.
                foreach (DB::table('package_items')->where('service_id', $service->id)->get() as $item) {
                    DB::table('package_items')->where('id', $item->id)->update([
                        'quantity' => $item->quantity * 4,
                        'original_price' => round((float) $item->original_price / 4, 3),
                        'agreed_price' => round((float) $item->agreed_price / 4, 3),
                        'updated_at' => $now,
                    ]);
                }
                DB::table('cart_items')->where('service_id', $service->id)->where('item_type', 'service')
                    ->update(['quantity' => 4, 'updated_at' => $now]);
            }
        }

        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn(['images', 'pricing_unit', 'duration_minutes']);
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->json('images')->nullable();
            $table->string('pricing_unit', 100)->default('');
            $table->unsignedInteger('duration_minutes')->nullable();
        });
        foreach (DB::table('service_images')->orderBy('sort_order')->get()->groupBy('service_id') as $serviceId => $rows) {
            DB::table('services')->where('id', $serviceId)->update(['images' => json_encode($rows->pluck('path')->values())]);
        }
        DB::statement('ALTER TABLE services DROP CONSTRAINT chk_service_delivery_fee');
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('delivery_fee');
        });
        Schema::dropIfExists('service_images');
    }
};
