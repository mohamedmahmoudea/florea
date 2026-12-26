<?php

namespace App\Support;

/**
 * The measures of a piece, in the shape the catalog gives the store: {"unit": "cm", "l": [25, 30], "w": [15], "h": [..], "d": [..]}.
 * One number is a fixed measure, two are a range. A product keeps it as it is (products.dims), a size in its own columns.
 */
final class Dimensions
{
    /** key in the catalog => column of product_sizes, in the order they are read out */
    public const SIDES = ['l' => 'length', 'w' => 'width', 'h' => 'height', 'd' => 'diameter'];

    public const UNITS = ['cm' => ['ar' => 'سم', 'en' => 'cm'], 'mm' => ['ar' => 'مم', 'en' => 'mm'], 'm' => ['ar' => 'متر', 'en' => 'm']];

    public const LABELS = [
        'l' => ['ar' => 'الطول', 'en' => 'Length'], 'w' => ['ar' => 'العرض', 'en' => 'Width'],
        'h' => ['ar' => 'الارتفاع', 'en' => 'Height'], 'd' => ['ar' => 'القطر', 'en' => 'Diameter'],
    ];

    /**
     * From fields or columns named length_from, length_to, … unit.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>|null null when nothing is measured
     */
    public static function fromFields(array $row): ?array
    {
        $out = [];
        foreach (self::SIDES as $key => $side) {
            $from = self::number($row[$side.'_from'] ?? null);
            $to = self::number($row[$side.'_to'] ?? null);
            if ($from !== null) {
                $out[$key] = $to === null || $to == $from ? [$from] : [$from, $to];
            }
        }

        return $out === [] ? null : ['unit' => self::unit($row['unit'] ?? null)] + $out;
    }

    /** The other way round, every column named. @param array<string, mixed>|null $dims @return array<string, mixed> */
    public static function toFields(?array $dims): array
    {
        $out = ['unit' => self::unit($dims['unit'] ?? null)];
        foreach (self::SIDES as $key => $side) {
            $out[$side.'_from'] = $dims[$key][0] ?? null;
            $out[$side.'_to'] = $dims[$key][1] ?? null;
        }

        return $out;
    }

    /** One line: «25–30 × 15 سم»، «قطر 20 سم»; '' when nothing is measured. */
    public static function text(?array $dims, string $lang = 'ar'): string
    {
        if (! $dims) {
            return '';
        }
        $unit = self::UNITS[self::unit($dims['unit'] ?? null)][$lang];
        $sides = array_filter(array_map(fn (string $k) => isset($dims[$k]) ? self::range($dims[$k]) : null, ['l', 'w', 'h']));
        $parts = $sides === [] ? [] : [implode(' × ', $sides).' '.$unit];
        if (isset($dims['d'])) {
            $parts[] = ($lang === 'ar' ? 'قطر ' : 'diameter ').self::range($dims['d']).' '.$unit;
        }

        return implode($lang === 'ar' ? '، ' : ', ', $parts);
    }

    /** Each measure by its name: «الطول» => «من 25 إلى 30 سم». @return array<string, string> */
    public static function rows(?array $dims, string $lang = 'ar'): array
    {
        $out = [];
        $unit = self::UNITS[self::unit($dims['unit'] ?? null)][$lang];
        foreach (array_keys(self::SIDES) as $k) {
            if ($v = $dims[$k] ?? null) {
                $out[self::LABELS[$k][$lang]] = (isset($v[1])
                    ? ($lang === 'ar' ? 'من '.self::plain($v[0]).' إلى '.self::plain($v[1]) : self::plain($v[0]).' to '.self::plain($v[1]))
                    : self::plain($v[0])).' '.$unit;
            }
        }

        return $out;
    }

    /** 25.0 is 25, 12.5 stays 12.5; what is not a positive number is null. */
    public static function number(mixed $v): int|float|null
    {
        if (! is_numeric($v) || $v <= 0) {
            return null;
        }
        $n = round((float) $v, 2);

        return $n == (int) $n ? (int) $n : $n;
    }

    public static function plain(int|float $n): string
    {
        return (string) self::number($n);
    }

    private static function range(array $v): string
    {
        return isset($v[1]) ? self::plain($v[0]).'–'.self::plain($v[1]) : self::plain($v[0]);
    }

    private static function unit(mixed $unit): string
    {
        return is_string($unit) && isset(self::UNITS[$unit]) ? $unit : 'cm';
    }
}
