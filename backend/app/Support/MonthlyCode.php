<?php

namespace App\Support;

use App\Models\Setting;
use Carbon\CarbonImmutable;

/**
 * «كود الخصم الشهري» (docs/MONTHLY-CODE.md): what is typed in the dashboard and what it means for one month. A fixed amount off the
 * products for every account, once each Cairo month, under the month's own name. Kept in `settings.monthly`; off until switched on.
 */
final class MonthlyCode
{
    public const TZ = 'Africa/Cairo';

    /** Latin letters, digits and a dash, 3 to 20 of them. */
    public const PATTERN = '/^[A-Z0-9][A-Z0-9-]{1,18}[A-Z0-9]$/D';

    public const MAX_AMOUNT = 100000;

    public const AHEAD = 12;

    private const NAMES = [1 => 'JANUARY', 'FEBRUARY', 'MARCH', 'APRIL', 'MAY', 'JUNE', 'JULY', 'AUGUST', 'SEPTEMBER', 'OCTOBER', 'NOVEMBER', 'DECEMBER'];

    private const ARABIC = [1 => 'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];

    /** Whatever is saved, whole and within its limits. @return array<string, mixed> */
    public static function normalize(mixed $raw): array
    {
        $s = is_array($raw) ? $raw : [];
        $popup = is_array($s['popup'] ?? null) ? $s['popup'] : [];
        $mail = is_array($s['mail'] ?? null) ? $s['mail'] : [];

        $months = [];
        foreach (is_array($s['months'] ?? null) ? $s['months'] : [] as $month => $own) {
            if (! is_array($own) || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', (string) $month)) {
                continue;
            }
            $own = array_filter([
                'code' => self::code($own['code'] ?? null),
                'amount' => self::number($own['amount'] ?? null, 1),
                'min_subtotal' => self::number($own['min_subtotal'] ?? null, 0),
                'off' => (bool) ($own['off'] ?? false) ?: null,
            ], fn ($v) => $v !== null);
            if ($own !== []) {
                $months[$month] = $own;
            }
        }
        ksort($months);

        return [
            'enabled' => (bool) ($s['enabled'] ?? false),
            'amount' => self::number($s['amount'] ?? null, 1) ?? 20,
            'min_subtotal' => self::number($s['min_subtotal'] ?? null, 1),
            'months' => $months,
            'popup' => [
                'on' => (bool) ($popup['on'] ?? true),
                'repeat_days' => max(1, min(30, (int) ($popup['repeat_days'] ?? 7))),
                'members' => (bool) ($popup['members'] ?? true),
                'mobile' => (bool) ($popup['mobile'] ?? true),
                'desktop' => (bool) ($popup['desktop'] ?? true),
            ],
            'mail' => [
                'reminder' => (bool) ($mail['reminder'] ?? true),
                'days' => max(1, min(20, (int) ($mail['days'] ?? 7))),
                'hour' => max(8, min(21, (int) ($mail['hour'] ?? 10))),
                'start' => (bool) ($mail['start'] ?? false),
                'last' => (bool) ($mail['last'] ?? false),
            ],
        ];
    }

    /** The settings while the whole thing is on, null while it is off (or before its column exists). */
    public static function on(?Setting $setting = null): ?array
    {
        $raw = ($setting ?? Setting::current())->monthly;

        return is_array($raw) && ! empty($raw['enabled']) ? self::normalize($raw) : null;
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TZ);
    }

    /** "2026-12" */
    public static function month(?CarbonImmutable $at = null): string
    {
        return ($at ?? self::now())->format('Y-m');
    }

    /**
     * What one month gives: its own code, amount and minimum where they are set, the usual ones where they are not.
     *
     * @param  array<string, mixed>  $s  normalize()
     * @return array{month: string, code: string, amount: int, min: ?int, open: bool, last_day: string, days_left: int}
     */
    public static function term(array $s, ?string $month = null): array
    {
        $today = self::now()->startOfDay();
        $month ??= self::month($today);
        $own = $s['months'][$month] ?? [];
        $last = self::lastDay($month);
        $min = $own['min_subtotal'] ?? $s['min_subtotal'];

        return [
            'month' => $month,
            'code' => $own['code'] ?? self::NAMES[(int) substr($month, 5)],
            'amount' => (int) ($own['amount'] ?? $s['amount']),
            'min' => $min ? (int) $min : null, // 0 typed for one month: no minimum in it
            'open' => empty($own['off']),
            'last_day' => $last->toDateString(),
            'days_left' => max(0, (int) round($today->diffInDays($last))), // rounded: a day the clocks change is 23 or 25 hours
        ];
    }

    /** What it takes off this much of products, or null below the minimum. Never more than the products. */
    public static function discount(array $term, int $itemsTotal): ?int
    {
        return $itemsTotal <= 0 || $itemsTotal < (int) $term['min'] ? null : min($term['amount'], $itemsTotal);
    }

    public static function lastDay(string $month): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $month.'-01', self::TZ)->endOfMonth()->startOfDay();
    }

    /** This month and the eleven after it. @return list<string> */
    public static function ahead(): array
    {
        $first = self::now()->startOfMonth();

        return array_map(fn (int $i) => $first->addMonthsNoOverflow($i)->format('Y-m'), range(0, self::AHEAD - 1));
    }

    public static function name(string $month): string
    {
        return self::ARABIC[(int) substr($month, 5)] ?? $month;
    }

    /** «ديسمبر 2026» */
    public static function label(string $month): string
    {
        return self::name($month).' '.substr($month, 0, 4);
    }

    public static function defaultCode(string $month): string
    {
        return self::NAMES[(int) substr($month, 5)];
    }

    /** A typed code as it is kept, or null when it is not one. */
    public static function code(mixed $raw): ?string
    {
        $code = is_string($raw) ? strtoupper(trim($raw)) : '';

        return preg_match(self::PATTERN, $code) ? $code : null;
    }

    /**
     * What the store's pages need before anyone signs in (assets/js/monthly.js). Nothing at all while it is off.
     *
     * @return array<string, mixed>|null
     */
    public static function forStore(?Setting $setting = null): ?array
    {
        if (($s = self::on($setting)) === null) {
            return null;
        }
        $t = self::term($s);

        return ['month' => $t['month'], 'code' => $t['code'], 'amount' => $t['amount'], 'min' => $t['min'], 'open' => $t['open'], 'popup' => $s['popup']];
    }

    private static function number(mixed $raw, int $min): ?int
    {
        return is_numeric($raw) && (int) $raw >= $min ? min((int) $raw, self::MAX_AMOUNT) : null;
    }
}
