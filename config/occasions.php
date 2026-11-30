<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Occasions wizard catalogue
|--------------------------------------------------------------------------
|
| The options the occasions wizard offers, in display order. The web wizard
| renders from here and the admin table labels stored keys from here.
|
| KEYS ARE A CONTRACT. The mobile app holds its own copy in
| constants/occasions.ts and submits these exact strings; they are what lands
| in occasion_requests. Add freely, but never rename or delete a key — old
| rows still carry it, and the admin table would stop being able to label them.
|
*/

return [

    // Step 1 — what they're celebrating (single select, 3x3 grid).
    'types' => [
        'birthday' => ['ar' => 'عيد ميلاد', 'en' => 'Birthday', 'emoji' => '🎂'],
        'graduation' => ['ar' => 'تخرّج', 'en' => 'Graduation', 'emoji' => '🎓'],
        'anniversary' => ['ar' => 'ذكرى سنوية', 'en' => 'Anniversary', 'emoji' => '❤️'],
        'wedding' => ['ar' => 'زواج', 'en' => 'Wedding', 'emoji' => '💍'],
        'engagement' => ['ar' => 'خطوبة', 'en' => 'Engagement', 'emoji' => '💐'],
        'gathering' => ['ar' => 'تجمّع', 'en' => 'Gathering', 'emoji' => '🎊'],
        'promotion' => ['ar' => 'ترقية', 'en' => 'Promotion', 'emoji' => '🎖️'],
        'national_day' => ['ar' => 'اليوم الوطني', 'en' => 'National Day', 'emoji' => '🇸🇦'],
        // Reveals a free-text field -> details.occasion_type_other
        'other' => ['ar' => 'أخرى', 'en' => 'Other', 'emoji' => '✨'],
    ],

    // Step 2 — what they're picturing (multi select, grouped chips, optional).
    'need_groups' => [
        'food' => ['ar' => 'الطعام والضيافة', 'en' => 'Food & hospitality'],
        'decorations' => ['ar' => 'الديكور والتنسيق', 'en' => 'Decorations'],
        'entertainment' => ['ar' => 'الترفيه والتصوير', 'en' => 'Entertainment & media'],
        'other' => ['ar' => 'غير ذلك', 'en' => 'Other'],
    ],

    'needs' => [
        'coffee' => ['group' => 'food', 'ar' => 'صبّابين', 'en' => 'Coffee service', 'emoji' => '☕'],
        'hospitality' => ['group' => 'food', 'ar' => 'ضيافة', 'en' => 'Hospitality', 'emoji' => '🍽️'],
        'dinner' => ['group' => 'food', 'ar' => 'عشاء', 'en' => 'Dinner', 'emoji' => '🍛'],
        'styling' => ['group' => 'decorations', 'ar' => 'تنسيق', 'en' => 'Styling', 'emoji' => '🎀'],
        'mirrors' => ['group' => 'decorations', 'ar' => 'مرايا', 'en' => 'Mirrors', 'emoji' => '🪞'],
        'lighting' => ['group' => 'decorations', 'ar' => 'إضاءات', 'en' => 'Lighting', 'emoji' => '💡'],
        'florals' => ['group' => 'decorations', 'ar' => 'تنسيق ورد', 'en' => 'Floral styling', 'emoji' => '💐'],
        'photography' => ['group' => 'entertainment', 'ar' => 'تصوير', 'en' => 'Photography', 'emoji' => '📸'],
        'sound' => ['group' => 'entertainment', 'ar' => 'صوتيات', 'en' => 'Sound', 'emoji' => '🎵'],
        'dj' => ['group' => 'entertainment', 'ar' => 'دي جي', 'en' => 'DJ', 'emoji' => '🎧'],
        'activities' => ['group' => 'entertainment', 'ar' => 'فعاليات وألعاب', 'en' => 'Activities', 'emoji' => '🎪'],
        // Reveals a free-text field -> details.needs_other
        'other' => ['group' => 'other', 'ar' => 'شيء آخر', 'en' => 'Something else', 'emoji' => '✨'],
    ],

    // Step 3 — quick-pick guest counts beside the number input.
    'guest_presets' => [5, 10, 20, 50, 100, 200, 300, 400, 500, 1000],

    // Step 4 — do they already have somewhere to hold it?
    'venue_statuses' => [
        'have' => ['ar' => 'لديّ مكان بالفعل', 'en' => 'I already have a place'],
        'help' => ['ar' => 'ساعدوني في إيجاد مكان', 'en' => 'Help me find a place'],
    ],

    // Planning flow — the event's colour theme (single select). Mirrors
    // OCCASION_THEMES in the app; `swatch` is the main colour for the admin.
    // `swatch` labels the admin table; `colors` are the app's swatch fan
    // (theme shades, darkest first, plus the white it's paired with).
    'themes' => [
        'white' => ['ar' => 'أبيض', 'en' => 'White', 'swatch' => '#E2DACB', 'colors' => ['#FFFFFF', '#F8F4EC', '#EFE8DC', '#E2DACB']],
        'black' => ['ar' => 'أسود', 'en' => 'Black', 'swatch' => '#111111', 'colors' => ['#111111', '#3A3A3A', '#6E6E6E', '#FFFFFF']],
        'pink' => ['ar' => 'وردي', 'en' => 'Pink', 'swatch' => '#E8628F', 'colors' => ['#E8628F', '#F4A3BF', '#FAD3E0', '#FFFFFF']],
        'baby_blue' => ['ar' => 'أزرق سماوي', 'en' => 'Baby blue', 'swatch' => '#6FAFE3', 'colors' => ['#6FAFE3', '#A6D0F2', '#D5EAFA', '#FFFFFF']],
        'lavender' => ['ar' => 'بنفسجي / خزامى', 'en' => 'Lavender', 'swatch' => '#8C6BCF', 'colors' => ['#8C6BCF', '#B39CE4', '#DDD2F4', '#FFFFFF']],
        'red' => ['ar' => 'أحمر', 'en' => 'Red', 'swatch' => '#B71C1C', 'colors' => ['#B71C1C', '#E53935', '#F4908A', '#FFFFFF']],
    ],

    // The styling pieces offered after the build sequence. Prices are rough
    // SAR ranges shown to the guest; `per_guests` ones scale with the guest
    // range (see guest_ranges.factor). `image` is the art under
    // public/images/occasions/build/ (one recoloured copy per theme).
    'items' => [
        'stand' => [
            'ar' => 'ستاند التصوير', 'en' => 'Photo stand', 'image' => 'photo-stand',
            'desc_ar' => 'خلفية تصوير مقوّسة مع تنسيق بالونات بدرجات ألوان ثيمك ولمسات ذهبية، ومكان لاسم صاحب المناسبة. يشمل التركيب والفك.',
            'desc_en' => "An arched photo backdrop with a balloon garland in your theme's shades, gold touches and a spot for the guest of honour's name. Setup and takedown included.",
            'price' => [450, 1200], 'per_guests' => false,
        ],
        'dining' => [
            'ar' => 'تنسيق طاولة طعام', 'en' => 'Dining table styling', 'image' => 'dining-table',
            'desc_ar' => 'تنسيق طاولة الضيوف: مفرش ورنر بألوان الثيم، صحون ومناديل مطوية، وفازات ورد في المنتصف. السعر يتغيّر حسب عدد الضيوف.',
            'desc_en' => 'Guest table styling: tablecloth and runner in your colours, plates, folded napkins and flower vases. Price depends on the guest count.',
            'price' => [350, 900], 'per_guests' => true,
        ],
        'venue' => [
            'ar' => 'تنسيق المكان', 'en' => 'Venue styling', 'image' => 'venue',
            'desc_ar' => 'ممر استقبال بسجادة بلون الثيم، أعمدة بالونات على الجانبين، وورود وبتلات تخلي أول خطوة للمكان تستاهل صورة.',
            'desc_en' => 'A welcome walkway with a runner in your theme colour, balloon columns on both sides and flowers and petals that make the entrance photo-worthy.',
            'price' => [900, 2500], 'per_guests' => false,
        ],
        'cake' => [
            'ar' => 'تنسيق طاولة الكيكة', 'en' => 'Cake table styling', 'image' => 'cake-table',
            'desc_ar' => 'طاولة كيكة بمفرش أنيق، ستاند للكيكة، وفازة ورد صغيرة بنفس درجات الألوان. الكيكة نفسها غير مشمولة.',
            'desc_en' => "A cake table with an elegant cloth, a cake stand and a small flower vase in matching shades. The cake itself isn't included.",
            'price' => [400, 1100], 'per_guests' => false,
        ],
    ],

    // Occasion cards on the flow's first screen, in display order. Only
    // `available` ones open the planning flow; the rest show "coming soon".
    'home_types' => [
        'birthday' => ['ar' => 'عيد ميلاد', 'en' => 'Birthday', 'available' => true],
        'graduation' => ['ar' => 'تخرج', 'en' => 'Graduation', 'available' => true],
        'anniversary' => ['ar' => 'ذكرى حب', 'en' => 'Love Anniversary', 'available' => false],
        'wedding' => ['ar' => 'زواج', 'en' => 'Wedding', 'available' => false],
        'promotion' => ['ar' => 'ترقية', 'en' => 'Promotion', 'available' => false],
        'newborn' => ['ar' => 'مولود جديد', 'en' => 'Newborn', 'available' => false],
        'other' => ['ar' => 'مناسبات أخرى', 'en' => 'Other occasions', 'available' => false],
    ],

    // Guest-count step: single-select ranges. `min` is sent as `guests`;
    // `factor` multiplies per_guests item prices (more tables to style).
    'guest_ranges' => [
        '1-10' => ['label' => '1–10', 'min' => 1, 'factor' => 1],
        '11-25' => ['label' => '11–25', 'min' => 11, 'factor' => 1.6],
        '26-50' => ['label' => '26–50', 'min' => 26, 'factor' => 2.6],
        '51-100' => ['label' => '51–100', 'min' => 51, 'factor' => 4],
        '101-200' => ['label' => '101–200', 'min' => 101, 'factor' => 6.5],
        '201-500' => ['label' => '201–500', 'min' => 201, 'factor' => 11],
        '500+' => ['label' => '500+', 'min' => 500, 'factor' => 16],
    ],

    'deposit' => [
        'amount_sar' => (int) env('OCCASION_DEPOSIT_SAR', 400),
        // How long one hosted payment page stays payable. The guest can get a
        // fresh one any time from My orders (pay-deposit).
        'invoice_minutes' => (int) env('OCCASION_DEPOSIT_INVOICE_MINUTES', 60),
    ],
];
