<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * From now on one order = one independent service booking
 * (one customer, one provider, one service, its own payment and commission).
 * The old "checkout parent order + vendor sub-orders" structure is removed.
 *
 * CHECK constraints have no schema-builder helper, so they are SQL statements
 * (the same style the original Fiesta migrations use).
 */
return new class extends Migration
{
    public function up(): void
    {
        // The old rule enforced the checkout/vendor hierarchy. It is replaced
        // below by "every booking belongs to exactly one provider".
        DB::statement('ALTER TABLE orders DROP CONSTRAINT chk_order_hierarchy');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['parent_order_id']);
            $table->dropIndex(['parent_order_id']);
            $table->dropColumn(['parent_order_id', 'type']);
        });

        Schema::table('orders', function (Blueprint $table) {
            // Groups bookings that were paid together in one Stripe Checkout.
            $table->uuid('checkout_group')->nullable()->after('order_reference')->index();

            $table->string('event_address', 500)->nullable()->after('vendor_id');
            $table->string('delivery_area', 150)->nullable()->after('event_address');
            $table->decimal('delivery_fee', 10, 3)->default(0)->after('delivery_area');

            $table->decimal('subtotal', 10, 3)->default(0)->after('delivery_fee');
            $table->decimal('discount_amount', 10, 3)->default(0)->after('subtotal');
            $table->decimal('total_amount', 10, 3)->change();

            // Snapshot: later commission changes never affect this booking.
            $table->decimal('commission_rate', 5, 2)->default(0)->after('total_amount');
            $table->decimal('commission_amount', 10, 3)->default(0)->after('commission_rate');

            // Fulfillment only. Payment state lives in payment_status.
            $table->enum('status', [
                'pending_payment', 'confirmed', 'preparing', 'ready', 'in_progress', 'completed', 'expired',
            ])->default('pending_payment')->change();

            // Unpaid bookings hold their slot until this time, then expire.
            $table->timestamp('expires_at')->nullable()->after('paid_at');

            // Timeline shown to the customer.
            $table->timestamp('confirmed_at')->nullable()->after('expires_at');
            $table->timestamp('preparing_at')->nullable()->after('confirmed_at');
            $table->timestamp('ready_at')->nullable()->after('preparing_at');
            $table->timestamp('in_progress_at')->nullable()->after('ready_at');
            $table->timestamp('completed_at')->nullable()->after('in_progress_at');

            $table->index(['status', 'expires_at']);
        });

        DB::statement('ALTER TABLE orders
            ADD CONSTRAINT chk_order_vendor CHECK (vendor_id IS NOT NULL),
            ADD CONSTRAINT chk_order_money CHECK (
                subtotal >= 0 AND discount_amount >= 0 AND delivery_fee >= 0
                AND commission_rate >= 0 AND commission_rate <= 100 AND commission_amount >= 0
            )');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE orders DROP CONSTRAINT chk_order_vendor, DROP CONSTRAINT chk_order_money');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['status', 'expires_at']);
            $table->dropIndex(['checkout_group']);
            $table->dropColumn([
                'checkout_group', 'event_address', 'delivery_area', 'delivery_fee', 'subtotal',
                'discount_amount', 'commission_rate', 'commission_amount', 'expires_at',
                'confirmed_at', 'preparing_at', 'ready_at', 'in_progress_at', 'completed_at',
            ]);
            $table->decimal('total_amount', 10, 2)->change();
            $table->enum('status', [
                'pending_payment', 'paid', 'preparing', 'ready', 'delivered', 'completed', 'failed', 'expired',
            ])->default('pending_payment')->change();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('parent_order_id')->nullable()->after('order_reference')->constrained('orders');
            $table->index('parent_order_id');
            $table->enum('type', ['checkout', 'vendor'])->default('vendor')->after('vendor_id');
        });

        DB::statement("ALTER TABLE orders ADD CONSTRAINT chk_order_hierarchy CHECK (
            (type = 'checkout' AND parent_order_id IS NULL AND vendor_id IS NULL)
            OR (type = 'vendor' AND parent_order_id IS NOT NULL AND vendor_id IS NOT NULL))");
    }
};
