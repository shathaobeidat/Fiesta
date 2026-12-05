<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cancelling a paid booking, approved 2026-12-04.
 *
 * The provider can cancel a confirmed booking (before it is in progress);
 * the customer always gets a FULL refund. The money side is recorded in
 * payment_status ("refunded") and a "refund" financial transaction.
 */
return new class extends Migration
{
    private const STATUSES = ['pending_payment', 'confirmed', 'preparing', 'ready', 'in_progress', 'completed', 'expired'];

    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->enum('status', [...self::STATUSES, 'cancelled'])->default('pending_payment')->change();

            $table->timestamp('cancelled_at')->nullable()->after('completed_at');
            // Who cancelled (the provider today; kept generic for an admin later).
            $table->foreignId('cancelled_by')->nullable()->after('cancelled_at')->constrained('users');
            $table->string('cancellation_reason', 500)->nullable()->after('cancelled_by');
        });

        DB::statement("ALTER TABLE orders ADD CONSTRAINT chk_order_cancellation CHECK (
            (status = 'cancelled' AND cancelled_at IS NOT NULL)
            OR (status <> 'cancelled' AND cancelled_at IS NULL AND cancelled_by IS NULL)
        )");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE orders DROP CONSTRAINT chk_order_cancellation');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['cancelled_by']);
            $table->dropColumn(['cancelled_at', 'cancelled_by', 'cancellation_reason']);
        });

        // Cancelled bookings fall back to "expired" (they no longer hold a place either).
        DB::table('orders')->where('status', 'cancelled')->update(['status' => 'expired']);

        Schema::table('orders', function (Blueprint $table) {
            $table->enum('status', self::STATUSES)->default('pending_payment')->change();
        });
    }
};
