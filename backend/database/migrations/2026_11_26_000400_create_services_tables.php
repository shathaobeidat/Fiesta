<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * services, service_event_types (many-to-many pivot), service_rules and blocked_dates.
 * Service management is not part of the admin dashboard, but orders, reviews and
 * favorites reference services, so the tables are part of the approved schema.
 *
 * CHECK constraints use DB::statement because the schema builder has no helper for them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('users');
            $table->foreignId('category_id')->constrained('categories');
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('price', 10, 2);
            $table->string('pricing_unit', 100);
            $table->json('images')->nullable();
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();

            $table->index(['vendor_id', 'is_active']);
            $table->index(['category_id', 'is_active']);
        });
        DB::statement('ALTER TABLE services ADD CONSTRAINT chk_service_price CHECK (price >= 0)');

        Schema::create('service_event_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained('services');
            $table->foreignId('event_type_id')->constrained('event_types');
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['service_id', 'event_type_id']);
            $table->index(['event_type_id', 'service_id']);
        });

        Schema::create('service_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained('services');
            $table->integer('min_quantity');
            $table->integer('max_quantity');
            $table->integer('advance_notice_days');
            $table->integer('daily_limit')->nullable();
            $table->integer('weekly_limit')->nullable()->comment('Week runs Saturday through Friday');
            $table->softDeletes();
            $table->timestamps();

            $table->index(['service_id', 'min_quantity', 'max_quantity']);
        });
        DB::statement('ALTER TABLE service_rules
            ADD CONSTRAINT chk_rule_min_quantity CHECK (min_quantity > 0),
            ADD CONSTRAINT chk_rule_range CHECK (max_quantity >= min_quantity),
            ADD CONSTRAINT chk_rule_notice CHECK (advance_notice_days >= 0),
            ADD CONSTRAINT chk_rule_daily_limit CHECK (daily_limit IS NULL OR daily_limit >= 0),
            ADD CONSTRAINT chk_rule_weekly_limit CHECK (weekly_limit IS NULL OR weekly_limit >= 0)');

        Schema::create('blocked_dates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->nullable()->constrained('users');
            $table->foreignId('service_id')->nullable()->constrained('services');
            $table->date('blocked_date');
            $table->string('reason', 500)->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['vendor_id', 'blocked_date']);
            $table->index(['service_id', 'blocked_date']);
        });
        DB::statement('ALTER TABLE blocked_dates ADD CONSTRAINT chk_blocked_scope CHECK (
            (vendor_id IS NOT NULL AND service_id IS NULL) OR (vendor_id IS NULL AND service_id IS NOT NULL)
        )');
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_dates');
        Schema::dropIfExists('service_rules');
        Schema::dropIfExists('service_event_types');
        Schema::dropIfExists('services');
    }
};
