<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('business_name_ar')->nullable()->after('business_name');
            $table->text('business_description_ar')->nullable()->after('business_description');
            // Provider-defined delivery areas: [{"area":"Abdoun","area_ar":"عبدون","fee":3.000}]
            $table->json('delivery_zones')->nullable()->after('business_logo_url');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['business_name_ar', 'business_description_ar', 'delivery_zones']);
        });
    }
};
