<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Booking rules for "All services" (2026-12-11): besides the provider's combined daily/weekly
 * limits, an advance notice that applies to every service of the provider (the stricter of this
 * and the service's own notice wins). Null = no provider-wide notice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('advance_notice_days')->nullable()->after('max_weekly_bookings');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('advance_notice_days');
        });
    }
};
