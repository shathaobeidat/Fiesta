<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Money movements: customer payments, platform commission, vendor earnings and payouts.
 * The commission amount itself is configured in code (config/fiesta.php), not stored here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->nullable()->constrained('orders');
            $table->foreignId('vendor_id')->nullable()->constrained('users');
            $table->enum('type', ['customer_payment', 'platform_commission', 'vendor_earning', 'vendor_payout']);
            $table->decimal('amount', 10, 2);
            $table->enum('status', ['pending', 'available', 'paid', 'failed'])->default('pending');
            $table->string('payment_method', 100)->nullable();
            $table->string('transaction_reference')->nullable()->unique();
            $table->timestamp('paid_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['order_id', 'type']);
            $table->index(['vendor_id', 'status']);
            $table->index(['type', 'status', 'created_at']);
        });
        DB::statement("ALTER TABLE financial_transactions
            ADD CONSTRAINT chk_transaction_amount CHECK (amount >= 0),
            ADD CONSTRAINT chk_transaction_references CHECK (
                (type = 'customer_payment' AND order_id IS NOT NULL AND vendor_id IS NULL)
                OR (type = 'platform_commission' AND order_id IS NOT NULL)
                OR (type = 'vendor_earning' AND order_id IS NOT NULL AND vendor_id IS NOT NULL)
                OR (type = 'vendor_payout' AND vendor_id IS NOT NULL)
            )");
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_transactions');
    }
};
