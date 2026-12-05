<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Service details page (approved 2026-12-04).
 *
 * specifications — facts about the service, by category (only the fields that apply):
 *   {"flavors": {"en": "Vanilla, chocolate", "ar": "فانيلا، شوكولاتة"}, "allergens": {...}}
 *   Allowed keys per category are listed in config/fiesta_services.php.
 *
 * choice_groups — what the customer chooses before adding to the bag (size, flavour, colour...):
 *   [{"key": "flavor", "name": "Flavour", "name_ar": "النكهة", "required": true,
 *     "options": [{"key": "vanilla", "name": "Vanilla", "name_ar": "فانيلا", "price": 0}]}]
 *   "price" is an optional extra amount for the booking (JOD), set by the provider.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->json('specifications')->nullable()->after('inclusions');
            $table->json('choice_groups')->nullable()->after('specifications');
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn(['specifications', 'choice_groups']);
        });
    }
};
