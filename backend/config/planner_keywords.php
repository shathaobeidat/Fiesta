<?php

/*
|--------------------------------------------------------------------------
| Words the AI Planner's text reader recognises (used when Claude is unavailable)
|--------------------------------------------------------------------------
| Keys are catalogue slugs. Matching is case-insensitive and also checks the
| catalogue's own English and Arabic names, so these lists only add synonyms.
| Add words here to teach the reader; no code change is needed.
*/

return [
    'event_types' => [
        'birthday' => ['birthday', 'b-day', 'bday', 'turns', 'turning', 'عيد ميلاد', 'عيد الميلاد', 'ميلاد'],
        'engagement' => ['engagement', 'engaged', 'proposal', 'خطوبة', 'خطوبه', 'خطبة', 'خطبه'],
        'graduation' => ['graduation', 'graduate', 'graduating', 'تخرج', 'تخرّج', 'التخرج'],
        'katb-kitab' => ['katb kitab', 'katb el kitab', 'katb al kitab', 'kitab', 'كتب كتاب', 'كتب الكتاب', 'كتاب'],
        'private-celebration' => ['private celebration', 'private party', 'small gathering', 'get-together', 'احتفال خاص', 'عزومة'],
        'baby-shower' => ['baby shower', 'gender reveal', 'newborn', 'استقبال مولود', 'استقبال المولود', 'مولود', 'سبوع'],
    ],

    'categories' => [
        'sweets' => ['sweet', 'sweets', 'cake', 'cakes', 'cupcake', 'cupcakes', 'dessert', 'desserts', 'chocolate', 'macaron', 'macarons', 'cookies', 'حلويات', 'حلو', 'كيك', 'كيكة', 'كيكه', 'تورتة', 'شوكولاتة', 'شوكولا', 'معمول'],
        'gifts' => ['gift', 'gifts', 'favor', 'favors', 'favour', 'favours', 'hamper', 'giveaway', 'giveaways', 'هدايا', 'هدية', 'توزيعات', 'تذكارات'],
        'printing' => ['print', 'printing', 'printed', 'invitation', 'invitations', 'invites', 'cards', 'stickers', 'labels', 'welcome sign', 'banner', 'طباعة', 'مطبوعات', 'دعوات', 'دعوة', 'بطاقات', 'ستيكرز', 'ملصقات', 'لافتة', 'لوحة ترحيب', 'لوحات ترحيب'],
        'photography' => ['photo', 'photos', 'photography', 'photographer', 'pictures', 'camera', 'photo booth', 'video', 'videographer', 'تصوير', 'مصور', 'مصورا', 'مصوّر', 'صور', 'فوتو'],
        'catering' => ['catering', 'buffet', 'food', 'dinner', 'lunch', 'canape', 'canapes', 'canapés', 'coffee', 'tea', 'hospitality', 'ضيافة', 'بوفيه', 'أكل', 'اكل', 'عشاء', 'غداء', 'قهوة', 'شاي', 'مقبلات'],
        'decoration' => ['decoration', 'decorations', 'decor', 'décor', 'balloon', 'balloons', 'flower', 'flowers', 'floral', 'styling', 'backdrop', 'arch', 'ديكور', 'ديكورا', 'زينة', 'تزيين', 'بالونات', 'بالون', 'ورد', 'ورود', 'تنسيق'],
    ],

    // Style and colour words copied into "Theme or colours" (kept in the customer's own wording).
    'theme' => [
        'elegant', 'classic', 'modern', 'minimal', 'boho', 'rustic', 'vintage', 'luxury', 'romantic', 'floral', 'garden', 'pastel',
        'pink', 'blush', 'rose', 'lavender', 'purple', 'lilac', 'gold', 'golden', 'silver', 'white', 'ivory', 'cream', 'beige',
        'green', 'sage', 'blue', 'navy', 'red', 'burgundy', 'black', 'yellow', 'peach',
        'أنيق', 'أنيقة', 'كلاسيكي', 'عصري', 'بسيط', 'فاخر', 'رومانسي', 'باستيل', 'وردي', 'زهري', 'لافندر', 'بنفسجي', 'ذهبي', 'فضي',
        'أبيض', 'عاجي', 'بيج', 'أخضر', 'أزرق', 'كحلي', 'أحمر', 'خمري', 'أسود', 'أصفر',
    ],
];
