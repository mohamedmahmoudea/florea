<?php

namespace App\Support;

use App\Models\Product;

/** «تنويه الشغل اليدوي»: a line on the product's page, off until it is switched on, in the shop's words or the product's own. */
final class Handmade
{
    public const TEXT = [
        'ar' => 'نظرًا لأن منتجات فلوريا مصنوعة يدويًا بحب وعناية، قد تختلف المقاسات قليلًا من قطعة لأخرى.',
        'en' => 'As Floréa products are carefully handmade, dimensions may vary slightly from one piece to another.',
    ];

    /** @return array{ar: string, en: string}|null */
    public static function forStore(Product $p): ?array
    {
        return $p->handmade_note ? ['ar' => $p->handmade_ar ?: self::TEXT['ar'], 'en' => $p->handmade_en ?: self::TEXT['en']] : null;
    }

    /** @param array{ar?: string, en?: string}|null $hand @return array<string, mixed> */
    public static function fromStore(?array $hand): array
    {
        $own = fn (string $lang) => ($hand[$lang] ?? self::TEXT[$lang]) === self::TEXT[$lang] ? null : $hand[$lang];

        return ['handmade_note' => $hand !== null, 'handmade_ar' => $own('ar'), 'handmade_en' => $own('en')];
    }
}
