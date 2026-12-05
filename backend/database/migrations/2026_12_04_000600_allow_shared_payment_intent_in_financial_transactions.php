<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fix approved 2026-12-04.
 *
 * One Stripe Checkout page pays several bookings (several services, or a package)
 * with ONE payment intent, and each booking has its own payment row carrying that
 * same intent id. The old UNIQUE rule rejected the second row, so a bag with more
 * than one booking could never be confirmed. It becomes a normal index.
 *
 * Recording the same payment twice is still prevented by CheckoutService::recordPaid
 * (rows are locked and an already "paid" row is skipped).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_transactions', function (Blueprint $table) {
            $table->dropUnique(['stripe_payment_intent_id']);
            $table->index('stripe_payment_intent_id');
        });
    }

    public function down(): void
    {
        Schema::table('financial_transactions', function (Blueprint $table) {
            $table->dropIndex(['stripe_payment_intent_id']);
            $table->unique('stripe_payment_intent_id');
        });
    }
};
