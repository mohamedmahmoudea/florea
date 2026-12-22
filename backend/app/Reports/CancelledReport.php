<?php

namespace App\Reports;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Reports\Kit\Column;
use App\Reports\Kit\Report;
use App\Reports\Kit\Section;
use Illuminate\Database\Eloquent\Builder;

/**
 * «الملغي»: the orders that did not become sales, when it happened, what was written about it, and the money still held on them.
 * The shop makes to order and records no returns, so there is no «مرتجع» here as there is in the sister shop.
 */
final class CancelledReport
{
    public static function make(Period $period): Report
    {
        $all = tap(Order::query(), fn (Builder $q) => $period->apply($q))->count();
        $orders = tap(Order::query()->withMoney()->where('orders.status', OrderStatus::Cancelled->value), fn (Builder $q) => $period->apply($q))
            ->with('events')->orderByDesc('orders.created_at')->orderByDesc('orders.id')->get();
        $total = fn (Order $o): ?int => $o->price_pending ? null : $o->total();
        $held = (int) $orders->sum('paid');

        return new Report('cancelled', 'الملغي', $period->label(), [
            ['label' => 'ملغي', 'value' => $orders->count(), 'type' => Column::INT],
            ['label' => 'نسبتهم من الطلبات', 'value' => $all ? round($orders->count() / $all * 100, 1) : null, 'type' => Column::PERCENT],
            ['label' => 'قيمتهم', 'value' => (int) $orders->sum($total), 'type' => Column::MONEY, 'tone' => 'bad'],
            ['label' => 'مدفوع ولسه مارجعش', 'value' => $held, 'type' => Column::MONEY, 'tone' => $held > 0 ? 'bad' : 'good'],
        ], [
            new Section('الملغي', [
                new Column('date', 'تاريخ الطلب', Column::DATE, 12),
                new Column('code', 'الطلب', Column::CODE, 10),
                new Column('name', 'العميل', width: 18),
                new Column('phone', 'الموبايل', Column::CODE, 13),
                new Column('governorate', 'المحافظة', width: 12),
                new Column('at', 'اتلغى يوم', Column::DATE, 12),
                new Column('total', 'الإجمالي', Column::MONEY, 12, total: true),
                new Column('paid', 'مدفوع ولسه مارجعش', Column::MONEY, 14, total: true),
                new Column('why', 'المكتوب عنه', width: 24),
            ], $orders->map(function (Order $o) use ($total) {
                $log = self::cancelling($o);

                return [
                    'date' => $o->created_at,
                    'code' => $o->code,
                    'name' => $o->customer_name,
                    'phone' => $o->phone,
                    'governorate' => $o->governorate,
                    'at' => $log?->at,
                    'total' => $total($o),
                    'paid' => (int) $o->paid,
                    'why' => $log?->note,
                ];
            })->all()),
        ], [], null, ['بتاريخ الطلب نفسه، مش بتاريخ الإلغاء.', 'المدفوع اللي لسه مارجعش = الدفعات ناقص اللي اتسجّل «استرجاع» على الطلب.']);
    }

    /** The step that cancelled it: a note written later under the same status is not it. */
    private static function cancelling(Order $o): ?OrderEvent
    {
        $found = null;
        foreach ($o->events->sortBy('id') as $e) {
            $found = $e->status === OrderStatus::Cancelled ? $found ?? $e : null;
        }

        return $found;
    }
}
