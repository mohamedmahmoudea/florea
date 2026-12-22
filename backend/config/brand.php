<?php

// The shop's look on reports, invoices and emails (app/Reports/Kit). Same keys in Rafeeq, Sumu and Floréa; only the values differ.
return [
    'slug' => 'florea',
    'name' => 'فلوريا',
    'slogan' => 'ورد كروشيه وهدايا معمولة بالإيد',
    'site' => 'floreahandmade.com',
    'logo' => 'logo-on-dark.png',
    'heading_font' => 'naskh',
    'rule' => 'dashed', // the stitched line of the store
    'colors' => [
        'dark' => '#482D43', 'accent' => '#E4A6B2', 'soft' => '#F3DCE0', 'paper' => '#FFF9F3', 'line' => '#DDD0CA',
        'ink' => '#2D202C', 'muted' => '#6B5866', 'good' => '#386449', 'bad' => '#9B3446', 'on_dark' => '#FFF9F3', 'chart' => '#875369',
    ],
    'labels' => [
        'currency' => 'ج.م', 'page' => 'صفحة', 'of' => 'من', 'made_at' => 'اتعمل يوم', 'filters' => 'الفلتر', 'total' => 'الإجمالي',
        'empty' => 'مفيش بيانات في الفترة دي.', 'summary' => 'الملخص', 'notes' => 'ملاحظات',
        'cut' => 'ظاهر هنا أول :max سطر من :count. الإجمالي محسوب على الكل، وكل السطور موجودة في ملف Excel.',
        'more' => 'و:n غيرهم في ملف Excel',
    ],
];
