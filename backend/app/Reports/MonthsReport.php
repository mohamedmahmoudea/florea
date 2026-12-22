<?php

namespace App\Reports;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Reports\Kit\Column;
use App\Reports\Kit\Report;
use App\Reports\Kit\Section;
use App\Support\Today;
use Carbon\CarbonImmutable;

/**
 * «ملخص السنة بالشهور»: every month of the year the period ends in (of every year with «كل الفترات»), beside the same month a year before.
 * Sales and profit are the ones of OrdersReport and ProfitFigures: the same orders, the same shares.
 */
final class MonthsReport
{
    private const NAMES = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} the first day of the first month and of the last one */
    private static function range(Period $period): array
    {
        $now = Today::date()->startOfMonth();
        $first = $period->isAll() ? $period->from->startOfMonth() : $period->to->startOfYear();
        $last = $period->isAll() ? $period->to->startOfMonth() : $period->to->endOfYear()->startOfMonth();

        return [$first, $last->greaterThan($now) ? $now->max($period->to->startOfMonth()) : $last]; // no empty months still to come
    }

    public static function count(Period $period): int
    {
        [$first, $last] = self::range($period);

        return ($last->year - $first->year) * 12 + $last->month - $first->month + 1;
    }

    public static function make(Period $period): Report
    {
        [$first, $last] = self::range($period);
        $months = [];
        for ($m = $first->subYear(); $m->lte($last); $m = $m->addMonth()) {
            $months[$m->format('Y-m')] = array_fill_keys(['orders', 'sales', 'cancelled', 'pending', 'pieces', 'revenue', 'discount', 'cost', 'missing'], 0);
        }
        $orders = Order::query()->withMoney()->with('items')
            ->where('orders.created_at', '>=', $first->subYear()->startOfDay()->toDateTimeString())
            ->where('orders.created_at', '<', $last->addMonth()->startOfDay()->toDateTimeString());
        foreach ($orders->lazyById(500, 'orders.id', 'id') as $o) {
            self::add($months[$o->created_at->format('Y-m')], $o);
        }

        $rows = [];
        for ($m = $first; $m->lte($last); $m = $m->addMonth()) {
            $now = $months[$m->format('Y-m')];
            $before = $months[$m->subYear()->format('Y-m')]['sales'];
            $rows[] = [
                'month' => self::NAMES[$m->month - 1].' '.$m->year,
                'short' => $m->format('n/Y'),
                'orders' => $now['orders'],
                'sales' => $now['sales'],
                'average' => $now['orders'] ? (int) round($now['sales'] / $now['orders']) : null,
                'cancelled' => $now['cancelled'],
                'profit' => ProfitFigures::profit($now),
                'before' => $before,
                'change' => $before ? round(($now['sales'] - $before) / $before * 100, 1) : null,
                'missing' => $now['missing'],
                'pending' => $now['pending'],
            ];
        }
        $sum = fn (string $key): int => (int) array_sum(array_column($rows, $key));
        $best = collect($rows)->where('sales', '>', 0)->sortByDesc('sales')->first();
        $profit = array_filter(array_column($rows, 'profit'), fn ($p) => $p !== null);

        return new Report('months', 'ملخص السنة بالشهور', $period->isAll() ? $period->label() : 'سنة '.$first->year, [
            ['label' => 'المبيعات', 'value' => $sum('sales'), 'type' => Column::MONEY],
            ['label' => 'الطلبات', 'value' => $sum('orders'), 'type' => Column::INT],
            ['label' => 'صافي الربح', 'value' => $profit === [] ? null : array_sum($profit), 'type' => Column::MONEY, 'tone' => array_sum($profit) < 0 ? 'bad' : 'good'],
            ['label' => 'ملغي', 'value' => $sum('cancelled'), 'type' => Column::INT],
            ['label' => 'أحسن شهر', 'value' => $best['month'] ?? null],
        ], [
            new Section('الشهور', [
                new Column('month', 'الشهر', width: 14),
                new Column('orders', 'الطلبات', Column::INT, 9, total: true),
                new Column('sales', 'المبيعات', Column::MONEY, 13, total: true),
                new Column('average', 'متوسط الطلب', Column::MONEY, 12),
                new Column('cancelled', 'ملغي', Column::INT, 8, total: true),
                new Column('profit', 'صافي الربح', Column::MONEY, 13, total: true),
                new Column('before', 'نفس الشهر قبلها بسنة', Column::MONEY, 17, total: true),
                new Column('change', 'الفرق', Column::PERCENT, 9),
            ], $rows),
        ], [], [
            'title' => 'المبيعات بالشهر (ج.م)',
            'points' => array_map(fn ($r) => ['label' => $r['short'], 'value' => $r['sales']], $rows),
        ], array_values(array_filter([
            'المبيعات = إجمالي كل طلب سعره معروف ومش ملغي، بيوم تسجيله، والربح بنفس حساب صفحة «الأرباح».',
            $sum('pending') ? 'السعر لسه ماتحددش في '.Words::orders($sum('pending')).'، فمش داخل في الأرقام دي.' : null,
            $sum('missing') ? 'برّه الربح: '.Words::pieces($sum('missing')).' من غير تكلفة متسجّلة.' : null,
            $last->equalTo(Today::date()->startOfMonth()) ? 'الشهر الحالي لسه ماخلصش، والفرق بيقارنه بالشهر كله من السنة اللي قبلها.' : null,
        ])));
    }

    /** @param array<string, int> $m */
    private static function add(array &$m, Order $o): void
    {
        if (! $o->isSale()) {
            $m[$o->status === OrderStatus::Cancelled ? 'cancelled' : 'pending']++;

            return;
        }
        $m['orders']++;
        $m['sales'] += $o->total();
        foreach (ProfitFigures::shares($o) as [$item, $discount]) {
            if ($item->unit_cost === null) {
                $m['missing'] += $item->qty;

                continue;
            }
            $m['pieces'] += $item->qty;
            $m['revenue'] += (int) $item->unit_price * $item->qty;
            $m['discount'] += $discount;
            $m['cost'] += $item->unit_cost * $item->qty;
        }
    }
}
