<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cart_items', function (Blueprint $table) {
            $table->time('start_time')->nullable()->after('event_date');
            $table->string('delivery_area', 150)->nullable()->after('guest_count');
            $table->string('event_address', 500)->nullable()->after('delivery_area');
            // Selected option keys, e.g. ["extra_hour"]; prices are always recalculated by the backend.
            $table->json('options')->nullable()->after('event_address');
            $table->text('notes')->nullable()->after('options');
        });
    }

    public function down(): void
    {
        Schema::table('cart_items', function (Blueprint $table) {
            $table->dropColumn(['start_time', 'delivery_area', 'event_address', 'options', 'notes']);
        });
    }
};
