<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_rules', function (Blueprint $table) {
            // Bookable time slots per weekday and how many bookings each slot accepts:
            // [{"day":"sat","start":"16:00","end":"20:00","capacity":2}]
            // Checked together with daily_limit and weekly_limit.
            $table->json('weekly_slots')->nullable()->after('weekly_limit');

            // One rule set per service.
            $table->unique('service_id');
        });
    }

    public function down(): void
    {
        Schema::table('service_rules', function (Blueprint $table) {
            $table->dropUnique(['service_id']);
            $table->dropColumn('weekly_slots');
        });
    }
};
