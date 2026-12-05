<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Checkout (2026-12-05): the customer adds an optional event end time and pins the event location
 * (replaces the typed address removed on 2026-12-04). Stored on every booking of the checkout.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->time('event_end_time')->nullable()->after('delivery_area');
            $table->decimal('location_lat', 10, 7)->nullable()->after('event_end_time');
            $table->decimal('location_lng', 10, 7)->nullable()->after('location_lat');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['event_end_time', 'location_lat', 'location_lng']);
        });
    }
};
