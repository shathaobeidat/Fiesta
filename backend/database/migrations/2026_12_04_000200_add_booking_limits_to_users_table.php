<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Provider-wide booking limits, approved 2026-12-04.
 *
 * They count every booked service of the provider (all of their services together),
 * on top of each service's own daily_limit / weekly_limit in service_rules.
 * The stricter limit wins. NULL means "no provider-wide limit".
 * The week runs Saturday → Friday (Amman time), like the service limits.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('max_daily_bookings')->nullable()->after('delivery_zones');
            $table->unsignedSmallInteger('max_weekly_bookings')->nullable()->after('max_daily_bookings');
        });

        DB::statement('ALTER TABLE users ADD CONSTRAINT chk_user_booking_limits CHECK (
            (max_daily_bookings IS NULL OR max_daily_bookings > 0)
            AND (max_weekly_bookings IS NULL OR max_weekly_bookings > 0)
        )');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT chk_user_booking_limits');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['max_daily_bookings', 'max_weekly_bookings']);
        });
    }
};
