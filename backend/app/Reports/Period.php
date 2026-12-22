<?php

namespace App\Reports;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Support\Fmt;
use App\Support\Today;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The days a report covers: whole Cairo days, both ends included. Dates are stored in the app's own timezone, which is Cairo here
 * (config/app.php), so the bounds are compared as they are.
 */
final class Period
{
    public const CHOICES = [
        'today' => 'النهارده', 'yesterday' => 'امبارح', 'last7' => 'آخر 7 أيام', 'month' => 'الشهر ده', 'last_month' => 'الشهر اللي فات',
        'year' => 'السنة دي', 'last_year' => 'السنة اللي فاتت', 'custom' => 'من – إلى',
    ];

    /** No limit at all, offered only where a page says so («البيانات والتقارير»). */
    public const ALL = ['all' => 'كل الفترات'];

    public const DEFAULT = 'month';

    public const MAX_DAYS = 366;

    /** A chart of more days than this shows months. */
    private const DAILY_UP_TO = 62;

    private function __construct(public readonly string $key, public readonly CarbonImmutable $from, public readonly CarbonImmutable $to) {}

    /** ?period=…&from=…&to=…; a period nobody offers is the default one. $all: «كل الفترات» is offered too. @throws ValidationException */
    public static function fromRequest(Request $request, bool $all = false): self
    {
        $key = $request->query('period');
        $key = is_string($key) && isset(self::choices($all)[$key]) ? $key : self::DEFAULT;
        if ($key !== 'custom') {
            return self::of($key);
        }
        $from = self::day($request->query('from'));
        $to = self::day($request->query('to'));
        $problem = match (true) {
            $from === null || $to === null => 'اكتب يوم البداية ويوم النهاية.',
            $from->gt($to) => 'يوم البداية لازم يكون قبل يوم النهاية أو نفس اليوم.',
            self::span($from, $to) > self::MAX_DAYS => 'الفترة لحد '.self::MAX_DAYS.' يوم بس (سنة). قلّلها.',
            default => null,
        };
        if ($problem !== null) {
            throw ValidationException::withMessages(['from' => $problem]);
        }

        return new self('custom', $from, $to);
    }

    /** @return array<string, string> */
    public static function choices(bool $all = false): array
    {
        return $all ? array_diff_key(self::CHOICES, ['custom' => 1]) + self::ALL + self::CHOICES : self::CHOICES; // «من – إلى» stays the last
    }

    public static function of(string $key): self
    {
        $today = Today::date();
        [$from, $to] = match ($key) {
            'today' => [$today, $today],
            'yesterday' => [$today->subDay(), $today->subDay()],
            'last7' => [$today->subDays(6), $today],
            'last_month' => [$today->startOfMonth()->subMonth(), $today->startOfMonth()->subDay()],
            'year' => [$today->startOfYear(), $today],
            'last_year' => [$today->startOfYear()->subYear(), $today->startOfYear()->subDay()],
            'all' => [self::firstDay() ?? $today, $today], // for the days of a chart; apply() sets no limit
            default => [$today->startOfMonth(), $today],
        };

        return new self($key, $from, $to);
    }

    public function isAll(): bool
    {
        return $this->key === 'all';
    }

    /** @param Builder<Order> $query */
    public function apply(Builder $query, string $column = 'orders.created_at'): void
    {
        if ($this->isAll()) {
            return;
        }
        $query->where($column, '>=', $this->from->startOfDay()->toDateTimeString())
            ->where($column, '<=', $this->to->endOfDay()->toDateTimeString());
    }

    /** The same for a column that holds a day with no time, whichever way the database keeps it. @param Builder<Payment> $query */
    public function applyToDay(Builder $query, string $column): void
    {
        if (! $this->isAll()) {
            $query->whereDate($column, '>=', $this->from->toDateString())->whereDate($column, '<=', $this->to->toDateString());
        }
    }

    /** «من 2026/12/01 إلى 2026/12/14», or the one day: written as the kit writes its dates. */
    public function label(): string
    {
        if ($this->isAll()) {
            return self::ALL['all'];
        }
        $day = fn (CarbonImmutable $d) => $d->format('Y/m/d');

        return $this->from->equalTo($this->to) ? 'يوم '.$day($this->from) : 'من '.$day($this->from).' إلى '.$day($this->to);
    }

    /** Instead of the days, on a list that is always as it is now. */
    public static function current(): string
    {
        return 'كل البيانات الحالية: '.Today::date()->format('Y/m/d');
    }

    public function days(): int
    {
        return self::span($this->from, $this->to);
    }

    /** Rounded: a day the clocks change has 23 or 25 hours. */
    private static function span(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) round($from->diffInDays($to)) + 1;
    }

    public function byMonth(): bool
    {
        return $this->days() > self::DAILY_UP_TO;
    }

    /** Every day (or month) of the period, oldest first. @return array<string, string> key as bucket() gives it => the short label under a chart bar */
    public function buckets(): array
    {
        $out = [];
        if ($this->byMonth()) {
            for ($m = $this->from->startOfMonth(); $m->lte($this->to); $m = $m->addMonth()) {
                $out[$m->format('Y-m')] = $m->format('n/Y');
            }
        } else {
            for ($d = $this->from; $d->lte($this->to); $d = $d->addDay()->startOfDay()) { // a day the clocks go forward starts at 1:00
                $out[$d->format('Y-m-d')] = $d->format('j/n');
            }
        }

        return $out;
    }

    public function bucket(\DateTimeInterface $at): string
    {
        return $at->format($this->byMonth() ? 'Y-m' : 'Y-m-d');
    }

    /** «15/9» in a chart is enough; in a table it is a full date, as the kit writes its dates. */
    public static function bucketLabel(string $bucket): string
    {
        return str_replace('-', '/', $bucket);
    }

    /** @return array<string, string> for a link to the same days */
    public function query(): array
    {
        return ['period' => $this->key] + ($this->key === 'custom' ? ['from' => $this->from->toDateString(), 'to' => $this->to->toDateString()] : []);
    }

    /** The day of the first order or account, so no row of «كل الفترات» falls before its first day. */
    private static function firstDay(): ?CarbonImmutable
    {
        $first = array_filter([Order::query()->min('created_at'), Customer::query()->min('created_at')]);

        return $first === [] ? null : CarbonImmutable::parse(min($first), config('app.timezone'))->startOfDay();
    }

    private static function day(mixed $raw): ?CarbonImmutable
    {
        $raw = is_string($raw) ? trim((string) Fmt::latin($raw)) : '';
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[1] < 2000) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $raw, config('app.timezone'));
    }
}
