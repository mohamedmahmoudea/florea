<?php

namespace App\Reports;

/** Arabic counts: one, two, 3 to 10 and 11 up are each said their own way. */
final class Words
{
    /** count(2, 'قطعة واحدة', 'قطعتين', 'قطع', 'قطعة') → «قطعتين»; 7 → «7 قطع»; 15 → «15 قطعة» */
    public static function count(int $n, string $one, string $two, string $few, string $many): string
    {
        return match (true) {
            $n === 1 => $one,
            $n === 2 => $two,
            default => number_format($n).' '.($n % 100 >= 3 && $n % 100 <= 10 ? $few : $many),
        };
    }

    public static function pieces(int $n): string
    {
        return self::count($n, 'قطعة واحدة', 'قطعتين', 'قطع', 'قطعة');
    }

    public static function products(int $n): string
    {
        return self::count($n, 'منتج واحد', 'منتجين', 'منتجات', 'منتج');
    }

    public static function sizes(int $n): string
    {
        return self::count($n, 'مقاس واحد', 'مقاسين', 'مقاسات', 'مقاس');
    }

    public static function orders(int $n): string
    {
        return self::count($n, 'طلب واحد', 'طلبين', 'طلبات', 'طلب');
    }
}
