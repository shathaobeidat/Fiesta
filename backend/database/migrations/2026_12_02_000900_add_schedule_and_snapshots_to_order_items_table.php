<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            // Status now lives only on orders.status (no duplicated state).
            $table->dropColumn('status');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->time('start_time')->nullable()->after('event_date');
            $table->time('end_time')->nullable()->after('start_time');
            $table->unsignedInteger('guest_count')->nullable()->after('quantity');

            // Price snapshot: what the customer agreed to, even if the provider edits the service later.
            $table->string('pricing_method_snapshot', 30)->nullable()->after('service_name_snapshot');
            $table->json('options_snapshot')->nullable()->after('total_price_snapshot');

            $table->decimal('unit_price_snapshot', 10, 3)->change();
            $table->decimal('total_price_snapshot', 10, 3)->change();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('unit_price_snapshot', 10, 2)->change();
            $table->decimal('total_price_snapshot', 10, 2)->change();
            $table->dropColumn(['start_time', 'end_time', 'guest_count', 'pricing_method_snapshot', 'options_snapshot']);
            $table->enum('status', ['paid', 'preparing', 'ready', 'delivered', 'completed'])->default('paid')->after('total_price_snapshot');
        });
    }
};
