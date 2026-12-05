<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Data change approved 2026-12-04:
 *  - The "Decoration" category is now called "Themes & Decoration".
 *    Its slug stays "decoration" so existing links keep working.
 *  - New event type: Baby Shower (was out of scope in the first plan).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('categories')->where('slug', 'decoration')->update([
            'name' => 'Themes & Decoration',
            'name_ar' => 'ثيمات وديكور',
            'description' => 'Party themes, floral styling, balloons and celebration set-ups.',
            'description_ar' => 'ثيمات الحفلات وتنسيق الورود والبالونات وتجهيز ركن الاحتفال.',
            'updated_at' => now(),
        ]);

        if (! DB::table('event_types')->where('slug', 'baby-shower')->exists()) {
            DB::table('event_types')->insert([
                'name' => 'Baby Shower',
                'name_ar' => 'استقبال المولود',
                'slug' => 'baby-shower',
                'description' => 'Baby shower and new baby celebrations.',
                'description_ar' => 'حفلات استقبال المولود.',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('categories')->where('slug', 'decoration')->update([
            'name' => 'Decoration',
            'name_ar' => 'ديكور',
            'description' => 'Floral styling, balloons and celebration set-ups.',
            'description_ar' => 'تنسيق الورود والبالونات وتجهيز ركن الاحتفال.',
            'updated_at' => now(),
        ]);

        $babyShower = DB::table('event_types')->where('slug', 'baby-shower')->first();
        if ($babyShower) {
            DB::table('service_event_types')->where('event_type_id', $babyShower->id)->delete();
            DB::table('event_types')->where('id', $babyShower->id)->delete();
        }
    }
};
