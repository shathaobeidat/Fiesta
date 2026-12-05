<?php

/*
 * Arabic versions of Laravel's validation messages for the rules the customer-facing API uses.
 * Any rule not listed here falls back to English (config app.fallback_locale).
 */
return [
    'accepted' => 'يجب قبول حقل :attribute.',
    'after_or_equal' => 'يجب أن يكون حقل :attribute تاريخاً مساوياً لـ :date أو بعده.',
    'array' => 'يجب أن يكون حقل :attribute قائمة.',
    'between' => [
        'numeric' => 'يجب أن يكون حقل :attribute بين :min و:max.',
        'string' => 'يجب أن يكون طول حقل :attribute بين :min و:max حرفاً.',
        'array' => 'يجب أن يحتوي حقل :attribute على عدد عناصر بين :min و:max.',
    ],
    'boolean' => 'يجب أن تكون قيمة حقل :attribute صحيحة أو خاطئة.',
    'confirmed' => 'تأكيد حقل :attribute غير مطابق.',
    'current_password' => 'كلمة المرور غير صحيحة.',
    'date' => 'يجب أن يكون حقل :attribute تاريخاً صحيحاً.',
    'date_format' => 'يجب أن يطابق حقل :attribute الصيغة :format.',
    'different' => 'يجب أن يكون حقل :attribute مختلفاً عن :other.',
    'email' => 'يجب أن يكون حقل :attribute بريداً إلكترونياً صحيحاً.',
    'exists' => 'القيمة المختارة في حقل :attribute غير صحيحة.',
    'in' => 'القيمة المختارة في حقل :attribute غير صحيحة.',
    'integer' => 'يجب أن يكون حقل :attribute عدداً صحيحاً.',
    'max' => [
        'numeric' => 'يجب ألا يزيد حقل :attribute عن :max.',
        'string' => 'يجب ألا يزيد طول حقل :attribute عن :max حرفاً.',
        'array' => 'يجب ألا يحتوي حقل :attribute على أكثر من :max عنصراً.',
        'file' => 'يجب ألا يزيد حجم حقل :attribute عن :max كيلوبايت.',
    ],
    'min' => [
        'numeric' => 'يجب ألا يقل حقل :attribute عن :min.',
        'string' => 'يجب ألا يقل طول حقل :attribute عن :min أحرف.',
        'array' => 'يجب أن يحتوي حقل :attribute على :min عناصر على الأقل.',
    ],
    'numeric' => 'يجب أن يكون حقل :attribute رقماً.',
    'password' => [
        'letters' => 'يجب أن يحتوي حقل :attribute على حرف واحد على الأقل.',
        'mixed' => 'يجب أن يحتوي حقل :attribute على حرف كبير وحرف صغير على الأقل.',
        'numbers' => 'يجب أن يحتوي حقل :attribute على رقم واحد على الأقل.',
        'symbols' => 'يجب أن يحتوي حقل :attribute على رمز واحد على الأقل.',
        'uncompromised' => 'ظهرت قيمة حقل :attribute في تسريب بيانات. يرجى اختيار كلمة مرور أخرى.',
    ],
    'regex' => 'صيغة حقل :attribute غير صحيحة.',
    'required' => 'حقل :attribute مطلوب.',
    'required_with' => 'حقل :attribute مطلوب عند وجود :values.',
    'string' => 'يجب أن يكون حقل :attribute نصاً.',
    'unique' => 'قيمة حقل :attribute مستخدمة من قبل.',

    'attributes' => [
        'name' => 'الاسم',
        'email' => 'البريد الإلكتروني',
        'phone' => 'رقم الهاتف',
        'password' => 'كلمة المرور',
        'current_password' => 'كلمة المرور الحالية',
        'rating' => 'التقييم',
        'comment' => 'التعليق',
        'notes' => 'الملاحظات',
        'quantity' => 'الكمية',
        'guest_count' => 'عدد الضيوف',
        'delivery_area' => 'المنطقة',
        'event_address' => 'العنوان',
        'event_date' => 'تاريخ المناسبة',
        'event_time' => 'وقت المناسبة',
        'event.event_date' => 'تاريخ المناسبة',
        'event.event_time' => 'وقت المناسبة',
        'event.delivery_area' => 'المنطقة',
        'event.event_address' => 'العنوان',
        'text' => 'وصف المناسبة',
    ],
];
