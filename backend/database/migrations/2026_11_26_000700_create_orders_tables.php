<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * orders (main checkout + vendor suborders via parent_order_id) and order_items.
 *
 * A checkout row is what the customer pays once. Each vendor gets a child
 * "vendor" order that holds the service lines that vendor must fulfil.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_reference', 100)->unique();
            $table->foreignId('parent_order_id')->nullable()->constrained('orders');
            $table->foreignId('customer_id')->constrained('users');
            $table->foreignId('vendor_id')->nullable()->constrained('users')->comment('users.id for a vendor suborder');
            $table->enum('type', ['checkout', 'vendor']);
            $table->decimal('total_amount', 10, 2);
            $table->enum('status', [
                'pending_payment', 'paid', 'preparing', 'ready', 'delivered', 'completed', 'failed', 'expired',
            ])->default('pending_payment');
            $table->enum('payment_status', ['pending', 'paid', 'failed', 'refunded'])->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index('parent_order_id');
            $table->index(['customer_id', 'created_at']);
            $table->index(['vendor_id', 'status']);
            $table->index(['payment_status', 'created_at']);
        });
        DB::statement("ALTER TABLE orders
            ADD CONSTRAINT chk_order_amount CHECK (total_amount >= 0),
            ADD CONSTRAINT chk_order_hierarchy CHECK (
                (type = 'checkout' AND parent_order_id IS NULL AND vendor_id IS NULL)
                OR (type = 'vendor' AND parent_order_id IS NOT NULL AND vendor_id IS NOT NULL)
            )");

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->comment('Should reference a vendor suborder');
            $table->foreignId('service_id')->constrained('services');
            $table->foreignId('package_id')->nullable()->constrained('packages');
            $table->string('service_name_snapshot');
            $table->integer('quantity');
            $table->date('event_date');
            $table->decimal('unit_price_snapshot', 10, 2);
            $table->decimal('total_price_snapshot', 10, 2);
            $table->enum('status', ['paid', 'preparing', 'ready', 'delivered', 'completed'])->default('paid');
            $table->softDeletes();
            $table->timestamps();

            $table->index('order_id');
            $table->index(['service_id', 'event_date']);
        });
        DB::statement('ALTER TABLE order_items
            ADD CONSTRAINT chk_order_item_quantity CHECK (quantity > 0),
            ADD CONSTRAINT chk_order_item_unit_price CHECK (unit_price_snapshot >= 0),
            ADD CONSTRAINT chk_order_item_total CHECK (total_price_snapshot >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
