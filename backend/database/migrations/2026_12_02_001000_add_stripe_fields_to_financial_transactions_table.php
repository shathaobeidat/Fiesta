<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every Stripe payment attempt is one row (type = customer_payment).
 * Failed attempts stay recorded; the backend allows only one paid row per order.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_transactions', function (Blueprint $table) {
            $table->string('stripe_session_id')->nullable()->after('transaction_reference')->index();
            $table->string('stripe_payment_intent_id')->nullable()->unique()->after('stripe_session_id');
            $table->char('currency', 3)->default('JOD')->after('amount');
            $table->string('failure_reason', 500)->nullable()->after('status');

            $table->enum('type', ['customer_payment', 'platform_commission', 'vendor_earning', 'vendor_payout', 'refund'])->change();
            $table->decimal('amount', 10, 3)->change();
        });

        // Same rule as before, plus: a refund always belongs to an order.
        DB::statement('ALTER TABLE financial_transactions DROP CONSTRAINT chk_transaction_references');
        DB::statement("ALTER TABLE financial_transactions ADD CONSTRAINT chk_transaction_references CHECK (
            (type = 'customer_payment' AND order_id IS NOT NULL AND vendor_id IS NULL)
            OR (type = 'platform_commission' AND order_id IS NOT NULL)
            OR (type = 'vendor_earning' AND order_id IS NOT NULL AND vendor_id IS NOT NULL)
            OR (type = 'vendor_payout' AND vendor_id IS NOT NULL)
            OR (type = 'refund' AND order_id IS NOT NULL))");
    }

    public function down(): void
    {
        DB::table('financial_transactions')->where('type', 'refund')->delete();

        DB::statement('ALTER TABLE financial_transactions DROP CONSTRAINT chk_transaction_references');
        DB::statement("ALTER TABLE financial_transactions ADD CONSTRAINT chk_transaction_references CHECK (
            (type = 'customer_payment' AND order_id IS NOT NULL AND vendor_id IS NULL)
            OR (type = 'platform_commission' AND order_id IS NOT NULL)
            OR (type = 'vendor_earning' AND order_id IS NOT NULL AND vendor_id IS NOT NULL)
            OR (type = 'vendor_payout' AND vendor_id IS NOT NULL))");

        Schema::table('financial_transactions', function (Blueprint $table) {
            $table->decimal('amount', 10, 2)->change();
            $table->enum('type', ['customer_payment', 'platform_commission', 'vendor_earning', 'vendor_payout'])->change();
            $table->dropUnique(['stripe_payment_intent_id']);
            $table->dropIndex(['stripe_session_id']);
            $table->dropColumn(['stripe_session_id', 'stripe_payment_intent_id', 'currency', 'failure_reason']);
        });
    }
};
