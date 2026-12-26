<?php

namespace App\Support;

/**
 * The store's first-visit popup (assets/js/offer.js), in two styles:
 * - "photo": one product with its photo, its price and the price crossed out (Product::salePrice, struckPrice), all read from the product itself. The price the order
 *   charges is that product's price, so the popup never promises a price the bag does not apply.
 * - "list": a title and 1 to 6 products the admin ticks. The store writes each line itself from the product (its name, its price
 *   and its old price), so a line can never promise a price the bag does not charge; a product that is hidden or has lost
 *   its discount drops out of the list, and a list with nothing left is not shown. There is no free text for offers.
 * Stored in settings.popup; null means the default below, which is the popup the store had before this setting existed.
 * `version` changes whenever the content changes, so a visitor who closed one popup sees the next one.
 * `repeat` says how often the same visitor sees the same popup: on every visit, every `days` days, or once. It is not content: changing
 * it does not bring the popup back to anyone.
 */
class Popup
{
    public const STYLES = ['photo', 'list'];

    public const MAX_ITEMS = 6;

    public const REPEAT = ['visit', 'days', 'once'];

    public const MAX_DAYS = 30;

    public static function defaults(): array
    {
        return [
            'on' => true,
            'style' => 'photo',
            'product' => 'set-rose-letter',
            'title' => ['ar' => '', 'en' => ''],
            'items' => [],
            'cta' => ['ar' => '', 'en' => ''],
            'link' => '',
            'start' => null,
            'end' => null,
            'repeat' => 'visit',
            'days' => 7,
        ];
    }

    /** Stored value (or null) -> the full shape, unknown keys dropped. */
    public static function normalize(mixed $stored): array
    {
        $d = self::defaults();
        $s = is_array($stored) ? $stored : [];
        $pair = fn ($v, $fallback) => [
            'ar' => is_array($v) && is_string($v['ar'] ?? null) ? $v['ar'] : $fallback['ar'],
            'en' => is_array($v) && is_string($v['en'] ?? null) ? $v['en'] : $fallback['en'],
        ];
        $ids = fn ($v) => array_slice(array_values(array_unique(array_filter(is_array($v) ? $v : [], fn ($id) => is_string($id) && preg_match('/^[a-z0-9-]{1,60}$/', $id)))), 0, self::MAX_ITEMS);
        $date = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;

        return [
            'on' => (bool) ($s['on'] ?? $d['on']),
            'style' => in_array($s['style'] ?? null, self::STYLES, true) ? $s['style'] : $d['style'],
            'product' => is_string($s['product'] ?? null) && preg_match('/^[a-z0-9-]{1,60}$/', $s['product']) ? $s['product'] : $d['product'],
            'title' => $pair($s['title'] ?? null, $d['title']),
            'items' => $ids($s['items'] ?? []),
            'cta' => $pair($s['cta'] ?? null, $d['cta']),
            'link' => is_string($s['link'] ?? null) && self::linkOk($s['link']) ? $s['link'] : '',
            'start' => $date($s['start'] ?? null),
            'end' => $date($s['end'] ?? null),
            'repeat' => in_array($s['repeat'] ?? null, self::REPEAT, true) ? $s['repeat'] : $d['repeat'],
            'days' => max(1, min(self::MAX_DAYS, (int) ($s['days'] ?? $d['days']) ?: $d['days'])),
        ];
    }

    /** What the store reads (catalog settings.popup): the full shape plus its version. The usual rhythm is not said. */
    public static function forStore(mixed $stored): array
    {
        $p = self::normalize($stored);
        $again = ['repeat' => $p['repeat'], 'days' => $p['days']];
        $p = array_diff_key($p, $again);

        return $p + array_diff_assoc($again, ['repeat' => 'visit', 'days' => 7]) + ['version' => substr(sha1(json_encode($p, JSON_UNESCAPED_UNICODE)), 0, 10)];
    }

    /** A page of the store (/…, #…, ?…) or an https address. */
    public static function linkOk(string $link): bool
    {
        return $link === '' || (mb_strlen($link) <= 300 && preg_match('~^(https://[^\s<>"]+|/(?!/)[^\s<>"]*|[#?][^\s<>"]*)$~u', $link) === 1); // never //host
    }
}
