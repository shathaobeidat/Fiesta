<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->string('name_ar')->nullable()->after('name');
            $table->text('description_ar')->nullable()->after('description');

            // How the final price is calculated from `price`.
            $table->enum('pricing_method', ['fixed', 'per_item', 'per_person', 'package', 'duration'])
                ->default('fixed')->after('price');
            // Length of one booking; used for slot end time and auto-completion.
            $table->unsignedInteger('duration_minutes')->nullable()->after('pricing_method');

            // Paid add-ons: [{"key":"extra_hour","name":"Extra hour","name_ar":"ساعة إضافية","price":25.000}]
            $table->json('options')->nullable()->after('images');
            // What the service includes: [{"en":"Edited photos","ar":"صور معدلة"}]
            $table->json('inclusions')->nullable()->after('options');

            // JOD has 3 decimal places (1 JOD = 1000 fils).
            $table->decimal('price', 10, 3)->change();
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->decimal('price', 10, 2)->change();
            $table->dropColumn(['name_ar', 'description_ar', 'pricing_method', 'duration_minutes', 'options', 'inclusions']);
        });
    }
};
