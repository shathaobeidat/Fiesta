<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Availability (approved 2026-12-11):
 *  - Weekly times are removed. Every day is open within Fiesta's working hours, and the number of
 *    bookings is limited by the daily/weekly limits. A service with weekly times and no daily
 *    limit gets a daily limit equal to its busiest day's total capacity, so no service takes
 *    more bookings per day than before.
 *  - Blocked dates can repeat every month (repeat_monthly): the same day of every month from
 *    blocked_date onward.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        foreach (DB::table('service_rules')->whereNull('daily_limit')->whereNotNull('weekly_slots')->get(['id', 'weekly_slots']) as $rule) {
            $slots = json_decode((string) $rule->weekly_slots, true) ?: [];
            if (! $slots) {
                continue;
            }
            $perDay = [];
            foreach ($slots as $slot) {
                $perDay[$slot['day']] = ($perDay[$slot['day']] ?? 0) + (int) ($slot['capacity'] ?? 1);
            }
            DB::table('service_rules')->where('id', $rule->id)->update(['daily_limit' => max($perDay), 'updated_at' => $now]);
        }

        Schema::table('service_rules', function (Blueprint $table) {
            $table->dropColumn('weekly_slots');
        });

        Schema::table('blocked_dates', function (Blueprint $table) {
            $table->boolean('repeat_monthly')->default(false)->after('blocked_date');
            $table->index(['vendor_id', 'repeat_monthly']);
            $table->index(['service_id', 'repeat_monthly']);
        });
    }

    public function down(): void
    {
        Schema::table('blocked_dates', function (Blueprint $table) {
            $table->dropIndex(['vendor_id', 'repeat_monthly']);
            $table->dropIndex(['service_id', 'repeat_monthly']);
            $table->dropColumn('repeat_monthly');
        });
        Schema::table('service_rules', function (Blueprint $table) {
            $table->json('weekly_slots')->nullable();
        });
    }
};
