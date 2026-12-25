<?php

namespace App\Support;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Builder;

/**
 * One definition of every order filter, shared by the orders list and the Today cards/links
 * so a card's number and the list behind its link always agree.
 */
class OrderFilters
{
    /** Orders still on the "to deliver" side. */
    public const CLOSED = ['delivered', 'collected', ...OrderStatus::DEAD];

    public const DUE = ['week' => 'لازم يخلصوا الأسبوع ده', 'late' => 'ميعاد التسليم عدّى'];

    public const PRICE_PENDING = 'لسه ماتحددش';

    /** @param array<string, mixed> $f q, status, source, due (week|late), price (pending), created (today|month) */
    public static function apply(Builder $query, array $f): void
    {
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            self::search($query, $q);
        }
        if (OrderStatus::tryFrom((string) ($f['status'] ?? '')) !== null) {
            $query->where('orders.status', $f['status']);
        }
        if (OrderSource::tryFrom((string) ($f['source'] ?? '')) !== null) {
            $query->where('orders.source', $f['source']);
        }
        match ($f['due'] ?? '') {
            'week' => self::dueThisWeek($query),
            'late' => self::late($query),
            default => null,
        };
        if (($f['price'] ?? '') === 'pending') {
            self::pricePending($query);
        }
        match ($f['created'] ?? '') {
            'today' => self::createdToday($query),
            'month' => self::monthSales($query),
            default => null,
        };
    }

    public static function search(Builder $query, string $q): void
    {
        $phone = Phone::normalize($q);
        $like = '%'.addcslashes($q, '%_\\').'%';
        $digits = preg_replace('/\D/', '', strtr($q, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'])) ?? '';

        $query->where(function (Builder $w) use ($like, $phone, $digits) {
            $w->where('orders.code', 'like', $like)->orWhere('orders.customer_name', 'like', $like);
            if ($phone !== null) {
                $w->orWhere('orders.phone', $phone);
            } elseif (strlen($digits) >= 3) {
                $w->orWhere('orders.phone', 'like', '%'.$digits.'%');
            }
        });
    }

    /** Not delivered/cancelled/returned and due within 7 days (overdue included). */
    public static function dueThisWeek(Builder $query): void
    {
        $query->whereNotIn('orders.status', self::CLOSED)
            ->whereDate('orders.due_date', '<=', Today::date()->addDays(7)->toDateString());
    }

    /** Not delivered/cancelled/returned and its day has passed: what the dashboard marks «متأخر». */
    public static function late(Builder $query): void
    {
        $query->whereNotIn('orders.status', self::CLOSED)->whereDate('orders.due_date', '<', Today::date()->toDateString());
    }

    /** Not cancelled or returned, and still without a price. */
    public static function pricePending(Builder $query): void
    {
        $query->whereNotIn('orders.status', OrderStatus::DEAD)->where('orders.price_pending', true);
    }

    /** Created today (Cairo day), not cancelled or returned. */
    public static function createdToday(Builder $query): void
    {
        $day = Today::date();
        $query->whereNotIn('orders.status', OrderStatus::DEAD)
            ->where('orders.created_at', '>=', $day->startOfDay()->toDateTimeString())
            ->where('orders.created_at', '<=', $day->endOfDay()->toDateTimeString());
    }

    /** What counts as a sale everywhere (the Today card, every report): not cancelled or returned, and its price is known. */
    public static function sales(Builder $query): void
    {
        $query->whereNotIn('orders.status', OrderStatus::DEAD)->where('orders.price_pending', false);
    }

    /** Created this Cairo month, not cancelled or returned, price known: what counts as the month's sales. */
    public static function monthSales(Builder $query): void
    {
        $day = Today::date();
        self::sales($query);
        $query->where('orders.created_at', '>=', $day->startOfMonth()->toDateTimeString())
            ->where('orders.created_at', '<=', $day->endOfMonth()->toDateTimeString());
    }
}
