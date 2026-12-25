<?php

namespace App\Reports;

use App\Models\Order;
use App\Reports\Kit\Column;
use App\Reports\Kit\Report;
use App\Reports\Kit\Section;
use App\Support\OrderFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;

/** «القطع المباعة»: a row for every line of the period's sales, with the cost kept on it. The figures are the ones of «الأرباح». */
final class SoldItemsReport
{
    public static function make(Period $period): Report
    {
        $sums = array_fill_keys(['lines', 'qty', 'total', 'discount', 'cost', 'profit', 'missing'], 0);
        foreach (self::rows($period) as $row) {
            $sums['lines']++;
            foreach (['qty', 'total', 'discount', 'cost', 'profit'] as $key) {
                $sums[$key] += (int) $row[$key];
            }
            $sums['missing'] += $row['cost'] === null ? $row['qty'] : 0;
        }
        $known = $sums['qty'] > $sums['missing'];

        $notes = [
            'كل طلب مش ملغي ولا مرتجع وسعره معروف، نفس طلبات «المبيعات» في تقرير الطلبات. «الإجمالي» سعر القطعة وقت الطلب × العدد، قبل الخصم ومن غير الشحن.',
            '«صافي الربح» = الإجمالي − نصيب السطر من خصم الطلب − التكلفة.',
        ];
        if ($sums['missing']) {
            $notes[] = Words::pieces($sums['missing']).' من غير تكلفة متسجّلة، فخانة الربح قدامها فاضية.';
        }

        return new Report('sold-items', 'القطع المباعة', $period->label(), [
            ['label' => 'قطع اتباعت', 'value' => $sums['qty'], 'type' => Column::INT],
            ['label' => 'الإجمالي', 'value' => $sums['total'], 'type' => Column::MONEY, 'hint' => 'قبل الخصم ومن غير الشحن'],
            ['label' => 'الخصم', 'value' => $sums['discount'], 'type' => Column::MONEY],
            ['label' => 'صافي الربح', 'value' => $known ? $sums['profit'] : null, 'type' => Column::MONEY, 'tone' => $sums['profit'] < 0 ? 'bad' : 'good', 'hint' => 'للقطع اللي تكلفتها متسجّلة'],
        ], [
            new Section('القطع المباعة', [
                new Column('date', 'التاريخ', Column::DATE, 13),
                new Column('code', 'الطلب', Column::CODE, 12),
                new Column('name', 'المنتج', width: 32),
                new Column('colors', 'الألوان', width: 17),
                new Column('qty', 'العدد', Column::INT, 8, total: true),
                new Column('price', 'السعر', Column::MONEY, 11),
                new Column('total', 'الإجمالي', Column::MONEY, 12, total: true),
                new Column('cost', 'التكلفة', Column::MONEY, 12, total: true),
                new Column('profit', 'صافي الربح', Column::MONEY, 13, total: true),
                new Column('discount', 'نصيبه من الخصم', Column::MONEY, 16, total: true, pdf: false),
                new Column('product', 'كود المنتج', Column::CODE, 24, pdf: false),
                new Column('status', 'حالة الطلب', width: 14, pdf: false),
            ], LazyCollection::make(fn () => self::rows($period)), null, $sums['lines'], $sums),
        ], [], null, $notes);
    }

    /** The order lines of the period's sales; the query has `orders` joined. */
    public static function scope(Builder $query, Period $period): void
    {
        OrderFilters::sales($query);
        $period->apply($query);
    }

    /** @return \Generator<int, array<string, mixed>> */
    private static function rows(Period $period): \Generator
    {
        $orders = tap(Order::query()->withMoney()->with('items'), fn (Builder $q) => self::scope($q, $period));
        foreach ($orders->lazyById(500, 'orders.id', 'id') as $order) {
            foreach (ProfitFigures::shares($order) as [$item, $discount]) {
                $total = (int) $item->unit_price * $item->qty;
                $cost = $item->unit_cost === null ? null : $item->unit_cost * $item->qty;
                yield [
                    'date' => $order->created_at,
                    'code' => $order->code,
                    'name' => $item->name_snapshot,
                    'colors' => $item->colors,
                    'qty' => $item->qty,
                    'price' => (int) $item->unit_price,
                    'total' => $total,
                    'cost' => $cost,
                    'profit' => $cost === null ? null : $total - $discount - $cost,
                    'discount' => $discount,
                    'product' => $item->product_id,
                    'status' => $order->status->label(),
                ];
            }
        }
    }
}
