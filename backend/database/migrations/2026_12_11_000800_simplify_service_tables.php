<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Database simplification (approved 2026-12-11):
 *  1. users.advance_notice_days removed (the "All services" rule keeps only its combined limits).
 *  2. packages.available_dates removed (never used).
 *  3. service_images removed: services.images is a JSON list of stored paths, the first one is
 *     the primary photo. Order is kept (primary first, then the provider's order).
 *  4. service_rules removed: its five fields live on services, with the same checks.
 * cart_items is unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1 + 2
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('advance_notice_days'));
        Schema::table('packages', fn (Blueprint $t) => $t->dropColumn('available_dates'));

        // 3 + 4: new columns on services
        Schema::table('services', function (Blueprint $t) {
            $t->json('images')->nullable()->after('choice_groups');
            $t->unsignedInteger('min_quantity')->default(1)->after('images');
            $t->unsignedInteger('max_quantity')->default(1)->after('min_quantity');
            $t->unsignedSmallInteger('advance_notice_days')->default(1)->after('max_quantity');
            $t->unsignedInteger('daily_limit')->nullable()->after('advance_notice_days');
            $t->unsignedInteger('weekly_limit')->nullable()->after('daily_limit')->comment('Week runs Saturday through Friday');
        });

        $photos = DB::table('service_images')->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id')->get(['service_id', 'path'])->groupBy('service_id');
        foreach ($photos as $serviceId => $rows) {
            DB::table('services')->where('id', $serviceId)->update(['images' => json_encode($rows->pluck('path')->values()->all())]);
        }
        foreach (DB::table('service_rules')->whereNull('deleted_at')->get() as $rule) {
            DB::table('services')->where('id', $rule->service_id)->update([
                'min_quantity' => max(1, (int) $rule->min_quantity),
                'max_quantity' => max((int) $rule->max_quantity, max(1, (int) $rule->min_quantity)),
                'advance_notice_days' => max(0, (int) $rule->advance_notice_days),
                'daily_limit' => $rule->daily_limit,
                'weekly_limit' => $rule->weekly_limit,
            ]);
        }

        Schema::drop('service_images');
        Schema::drop('service_rules');

        DB::statement('ALTER TABLE services
            ADD CONSTRAINT chk_service_min_quantity CHECK (min_quantity > 0),
            ADD CONSTRAINT chk_service_quantity_range CHECK (max_quantity >= min_quantity),
            ADD CONSTRAINT chk_service_daily_limit CHECK (daily_limit IS NULL OR daily_limit >= 0),
            ADD CONSTRAINT chk_service_weekly_limit CHECK (weekly_limit IS NULL OR weekly_limit >= 0)');
    }

    public function down(): void
    {
        Schema::create('service_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->unique()->constrained('services');
            $table->integer('min_quantity');
            $table->integer('max_quantity');
            $table->integer('advance_notice_days');
            $table->integer('daily_limit')->nullable();
            $table->integer('weekly_limit')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('service_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained('services');
            $table->string('path', 1000);
            $table->string('original_name')->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedInteger('size')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['service_id', 'is_primary', 'sort_order']);
        });

        $now = now();
        foreach (DB::table('services')->get(['id', 'images', 'min_quantity', 'max_quantity', 'advance_notice_days', 'daily_limit', 'weekly_limit']) as $s) {
            DB::table('service_rules')->insert([
                'service_id' => $s->id, 'min_quantity' => $s->min_quantity, 'max_quantity' => $s->max_quantity,
                'advance_notice_days' => $s->advance_notice_days, 'daily_limit' => $s->daily_limit, 'weekly_limit' => $s->weekly_limit,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            foreach (array_values(json_decode((string) $s->images, true) ?: []) as $i => $path) {
                DB::table('service_images')->insert(['service_id' => $s->id, 'path' => $path, 'is_primary' => $i === 0, 'sort_order' => $i, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        DB::statement('ALTER TABLE services DROP CONSTRAINT chk_service_min_quantity, DROP CONSTRAINT chk_service_quantity_range,
            DROP CONSTRAINT chk_service_daily_limit, DROP CONSTRAINT chk_service_weekly_limit');
        Schema::table('services', fn (Blueprint $t) => $t->dropColumn(['images', 'min_quantity', 'max_quantity', 'advance_notice_days', 'daily_limit', 'weekly_limit']));
        Schema::table('packages', fn (Blueprint $t) => $t->json('available_dates')->nullable());
        Schema::table('users', fn (Blueprint $t) => $t->unsignedSmallInteger('advance_notice_days')->nullable()->after('max_weekly_bookings'));
    }
};
