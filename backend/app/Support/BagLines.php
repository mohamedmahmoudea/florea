<?php

namespace App\Support;

use App\Services\OrderPlacer;

/**
 * The favourites and the bag a store account keeps, in the store's own shapes (assets/js/common.js, state.cart):
 *   product line: {id, qty, size? | cs?, colors?, card?, photo?, photoLater?}, size = a size's id, cs = a special size {l, w, color, notes}
 *   custom line:  {kind: "custom", qty, spec: {type, colors[], occ, card}}
 * Anything else is refused whole (null), unknown keys are dropped, and both lists are capped. Prices are never kept:
 * the store prices from the catalog and the server prices every order itself.
 */
class BagLines
{
    public const MAX_LINES = 30;

    public const MAX_FAVOURITES = 300;

    private const ID = '/^[a-z0-9-]{1,60}$/';

    /** @return list<array<string, mixed>>|null */
    public static function clean(mixed $bag): ?array
    {
        if (! is_array($bag) || ! array_is_list($bag) || count($bag) > self::MAX_LINES) {
            return null;
        }
        $out = [];
        foreach ($bag as $line) {
            $clean = is_array($line) ? self::line($line) : null;
            if ($clean === null) {
                return null;
            }
            $out[] = $clean;
        }

        return $out;
    }

    /** @return list<string>|null */
    public static function favourites(mixed $ids): ?array
    {
        if (! is_array($ids) || ! array_is_list($ids) || count($ids) > self::MAX_FAVOURITES) {
            return null;
        }
        foreach ($ids as $id) {
            if (! is_string($id) || ! preg_match(self::ID, $id)) {
                return null;
            }
        }

        return array_values(array_unique($ids));
    }

    private static function line(array $l): ?array
    {
        $qty = $l['qty'] ?? null;
        if (! is_int($qty) || $qty < 1 || $qty > 20) {
            return null;
        }
        if (($l['kind'] ?? null) === 'custom') {
            $s = $l['spec'] ?? null;
            if (! is_array($s) || ! is_string($s['type'] ?? null) || ! preg_match(self::ID, $s['type'])) {
                return null;
            }
            $colors = $s['colors'] ?? [];
            if (! is_array($colors) || ! array_is_list($colors) || count($colors) > 10) {
                return null;
            }
            foreach ($colors as $c) {
                if (! self::text($c, 40)) {
                    return null;
                }
            }
            if (! self::text($s['occ'] ?? '', 80) || ! self::text($s['card'] ?? '', 200)) {
                return null;
            }

            return ['kind' => 'custom', 'qty' => $qty, 'spec' => [
                'type' => $s['type'], 'colors' => $colors, 'occ' => (string) ($s['occ'] ?? ''), 'card' => (string) ($s['card'] ?? ''),
            ]];
        }
        if (isset($l['kind']) && $l['kind'] !== 'product') {
            return null;
        }
        if (! is_string($l['id'] ?? null) || ! preg_match(self::ID, $l['id'])
            || ! self::text($l['colors'] ?? '', 120) || ! self::text($l['card'] ?? '', 200)) {
            return null;
        }
        $out = ['id' => $l['id'], 'qty' => $qty, 'colors' => (string) ($l['colors'] ?? ''), 'card' => (string) ($l['card'] ?? '')];
        if (isset($l['size'])) {
            if (! is_int($l['size']) || $l['size'] < 1) {
                return null;
            }
            $out['size'] = $l['size'];
        } elseif (isset($l['cs'])) {
            $cs = $l['cs'];
            if (! is_array($cs) || ! self::side($cs['l'] ?? null) || ! self::side($cs['w'] ?? null)
                || ! self::text($cs['color'] ?? '', 120) || ! self::text($cs['notes'] ?? '', 300)) {
                return null;
            }
            $out['cs'] = ['l' => $cs['l'], 'w' => $cs['w'], 'color' => (string) ($cs['color'] ?? ''), 'notes' => (string) ($cs['notes'] ?? '')];
        }
        $photo = $l['photo'] ?? null;
        if ($photo !== null && $photo !== '') {
            if (! is_string($photo) || ! preg_match(OrderPlacer::PHOTO_PATTERN, $photo)) {
                return null;
            }
            $out['photo'] = $photo;
        }
        if (($l['photoLater'] ?? false) === true) {
            $out['photoLater'] = true;
        }

        return $out;
    }

    private static function side(mixed $v): bool
    {
        return (is_int($v) || is_float($v)) && $v > 0 && $v <= CustomSize::MAX_SIDE;
    }

    private static function text(mixed $v, int $max): bool
    {
        return is_string($v) && mb_strlen($v) <= $max;
    }
}
