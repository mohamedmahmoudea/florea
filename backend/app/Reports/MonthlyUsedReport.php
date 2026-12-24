<?php

namespace App\Reports;

use App\Models\Order;
use App\Reports\Kit\Column;
use App\Reports\Kit\Report;
use App\Reports\Kit\Section;
use App\Services\Monthly\MonthlyOffer;
use Illuminate\Database\Eloquent\Builder;

/** «مين استخدم كود الشهر»: the orders that carry the month's discount and still stand, by the day of the order. */
final class MonthlyUsedReport
{
    public static function query(Period $period): Builder
    {
        return tap(MonthlyOffer::uses(), fn (Builder $q) => $period->apply($q));
    }

    public static function make(Period $period): Report
    {
        $count = self::query($period)->count();
        $saved = (int) self::query($period)->sum('orders.monthly_discount');

        return new Report('monthly-used', 'مين استخدم كود الشهر', $period->label(), [
            ['label' => 'الطلبات', 'value' => $count, 'type' => Column::INT],
            ['label' => 'العملاء', 'value' => self::query($period)->distinct()->count('customer_id'), 'type' => Column::INT],
            ['label' => 'إجمالي الخصم', 'value' => $saved, 'type' => Column::MONEY],
        ], [
            new Section('مين استخدم كود الشهر', [
                new Column('date', 'التاريخ', Column::DATE, 13),
                new Column('name', 'العميل', width: 22),
                new Column('phone', 'التليفون', Column::CODE, 15),
                new Column('code', 'الطلب', Column::CODE, 12),
                new Column('month', 'الشهر', Column::CODE, 11),
                new Column('monthly', 'كود الخصم', Column::CODE, 16),
                new Column('amount', 'الخصم', Column::MONEY, 12, total: true),
                new Column('total', 'إجمالي الطلب', Column::MONEY, 14, total: true),
            ], self::query($period)->withMoney()->orderByDesc('orders.created_at')->orderByDesc('orders.id')->lazy(500)->map(fn (Order $o) => [
                'date' => $o->created_at,
                'name' => $o->customer_name,
                'phone' => $o->phone,
                'code' => $o->code,
                'month' => $o->monthly_month,
                'monthly' => $o->monthly_code,
                'amount' => (int) $o->monthly_discount,
                'total' => $o->price_pending ? null : $o->total(),
            ]), null, $count),
        ], [], null, ['الطلب الملغي مش محسوب، لأن الكود بيرجع لصاحبه.']);
    }
}
