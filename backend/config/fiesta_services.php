<?php

/*
 * Service specifications shown on the details page, per category (approved 2026-12-04).
 * Only the keys listed for a service's category are displayed, so a cake never shows
 * "edited photos" and a photographer never shows "allergens". Adding a field = one line here.
 */
return [
    'specifications' => [
        'sweets' => [
            'flavors' => ['en' => 'Flavours', 'ar' => 'النكهات'],
            'size' => ['en' => 'Size', 'ar' => 'الحجم'],
            'allergens' => ['en' => 'Allergens', 'ar' => 'مسببات الحساسية'],
            'preparation_time' => ['en' => 'Preparation time', 'ar' => 'مدة التحضير'],
        ],
        'gifts' => [
            'customization' => ['en' => 'Customisation', 'ar' => 'التخصيص'],
            'available_choices' => ['en' => 'Available choices', 'ar' => 'الخيارات المتاحة'],
            'preparation_time' => ['en' => 'Preparation time', 'ar' => 'مدة التجهيز'],
        ],
        'printing' => [
            'sizes' => ['en' => 'Available sizes', 'ar' => 'المقاسات المتاحة'],
            'materials' => ['en' => 'Materials', 'ar' => 'الخامات'],
            'design_files' => ['en' => 'Design files', 'ar' => 'ملفات التصميم'],
            'printing_time' => ['en' => 'Printing time', 'ar' => 'مدة الطباعة'],
        ],
        'photography' => [
            'session_duration' => ['en' => 'Session duration', 'ar' => 'مدة الجلسة'],
            'edited_photos' => ['en' => 'Edited photos', 'ar' => 'الصور المعدّلة'],
            'delivery_time' => ['en' => 'Delivery time', 'ar' => 'مدة التسليم'],
        ],
        'catering' => [
            'menu' => ['en' => 'Menu', 'ar' => 'قائمة الطعام'],
            'delivery' => ['en' => 'Delivery & set-up', 'ar' => 'التوصيل والتجهيز'],
            'allergens' => ['en' => 'Allergens', 'ar' => 'مسببات الحساسية'],
        ],
        'decoration' => [
            'setup_includes' => ['en' => 'The set-up includes', 'ar' => 'يشمل التجهيز'],
            'colors' => ['en' => 'Colours & themes', 'ar' => 'الألوان والثيمات'],
            'setup_time' => ['en' => 'Set-up time', 'ar' => 'مدة التركيب'],
        ],
    ],
];
