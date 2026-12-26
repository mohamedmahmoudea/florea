<?php

namespace App\Support;

/**
 * «اطلب مقاس خاص»: a length and a width the customer types, in cm. products.custom_size keeps the owner's terms, with their switch:
 * {on, mode: quote|area, per, min, extra, max_l, max_w, min_l, min_w, lead}. `quote` has no price until the owner sets one, like a
 * custom gift; `area` is priced here and shown by the store with the same sum (assets/js). No discount is ever taken off it.
 */
final class CustomSize
{
    public const MODES = ['quote', 'area'];

    /** The longest side anyone can type, whatever the product says. */
    public const MAX_SIDE = 1000;

    /** @return array<string, mixed>|null the terms, only while they are on */
    public static function on(?array $terms): ?array
    {
        return ($terms['on'] ?? false) === true && in_array($terms['mode'] ?? null, self::MODES, true) ? $terms : null;
    }

    /** What the store is told. @return array<string, mixed>|null */
    public static function forStore(?array $terms): ?array
    {
        if (($t = self::on($terms)) === null) {
            return null;
        }
        $out = ['mode' => $t['mode']];
        if ($t['mode'] === 'area') {
            $out += ['per' => (int) ($t['per'] ?? 0), 'min' => (int) ($t['min'] ?? 0), 'extra' => (int) ($t['extra'] ?? 0)];
        }
        foreach (['maxL' => 'max_l', 'maxW' => 'max_w', 'minL' => 'min_l', 'minW' => 'min_w', 'lead' => 'lead'] as $key => $of) {
            if (isset($t[$of])) {
                $out[$key] = $t[$of];
            }
        }

        return $out;
    }

    /** The owner's terms back from what the store is told (a backup file). @return array<string, mixed> */
    public static function fromStore(array $c): array
    {
        return array_filter(['on' => true, 'mode' => ($c['mode'] ?? null) === 'area' ? 'area' : 'quote', 'per' => $c['per'] ?? null, 'min' => $c['min'] ?? null, 'extra' => $c['extra'] ?? null,
            'max_l' => $c['maxL'] ?? null, 'max_w' => $c['maxW'] ?? null, 'min_l' => $c['minL'] ?? null, 'min_w' => $c['minW'] ?? null, 'lead' => $c['lead'] ?? null], fn ($v) => $v !== null);
    }

    /** Whole pounds, rounded up, or null when the owner prices it. */
    public static function price(array $terms, float $length, float $width): ?int
    {
        if ($terms['mode'] !== 'area') {
            return null;
        }
        // rounded first, so 0.1 + 0.2 never adds a pound
        $area = (int) ceil(round($length * $width / 10000 * (int) ($terms['per'] ?? 0), 6));

        return max(1, max((int) ($terms['min'] ?? 0), $area) + (int) ($terms['extra'] ?? 0));
    }

    /** Why these two sides can't be made, in the customer's words; null when they can. */
    public static function refusal(array $terms, float $length, float $width): ?string
    {
        foreach ([['الطول', $length, 'l'], ['العرض', $width, 'w']] as [$name, $v, $side]) {
            $min = $terms['min_'.$side] ?? null;
            $max = $terms['max_'.$side] ?? null;
            if ($min !== null && $v < $min) {
                return $name.' أقل حاجة '.Dimensions::plain($min).' سم';
            }
            if ($max !== null && $v > $max) {
                return $name.' أكتر حاجة '.Dimensions::plain($max).' سم';
            }
        }

        return null;
    }

    /** What an order line keeps of it. @return array<string, mixed> */
    public static function snapshot(float $length, float $width, string $notes, int $lead): array
    {
        $dims = ['unit' => 'cm', 'l' => [Dimensions::number($length)], 'w' => [Dimensions::number($width)]];

        return ['special' => true, 'ar' => 'مقاس خاص', 'en' => 'Custom size', 'dimsAr' => Dimensions::text($dims), 'dimsEn' => Dimensions::text($dims, 'en'), 'lead' => $lead]
            + ($notes !== '' ? ['notes' => $notes] : []);
    }
}
