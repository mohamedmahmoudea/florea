<?php

namespace App\Reports;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Reports\Kit\Brand;
use App\Reports\Kit\Column;
use App\Reports\Kit\Report;
use App\Reports\Kit\Section;
use App\Support\OrderFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;

/** «تقرير الطلبات»: the orders placed in the period, with the list page's own filters (OrderFilters). */
final class OrdersReport
{
    /** @param array<string, string> $filters q, status, source, due, price: as the orders list sends them */
    public static function make(Period $period, array $filters): Report
    {
        $query = fn (): Builder => tap(Order::query()->withMoney(), function (Builder $q) use ($period, $filters) {
            OrderFilters::apply($q, ['created' => ''] + $filters);
            $period->apply($q);
        });

        $sums = array_fill_keys(['count', 'sales', 'sale_orders', 'paid', 'cancelled', 'returned', 'dead_total', 'dead_paid', 'pending', 'remaining', 'overpaid'], 0);
        $buckets = array_fill_keys(array_keys($period->buckets()), 0);
        $byStatus = [];
        foreach ($query()->lazyById(500, 'orders.id', 'id') as $o) {
            $paid = (int) $o->paid;
            $sums['count']++;
            $sums['paid'] += $paid;
            $s = &$byStatus[$o->status->value];
            $s ??= ['count' => 0, 'total' => 0, 'paid' => 0, 'remaining' => 0];
            $s['count']++;
            $s['paid'] += $paid;
            if ($o->status->dead()) {
                $sums[$o->status === OrderStatus::Cancelled ? 'cancelled' : 'returned']++;
                $sums['dead_paid'] += $paid;
                $sums['dead_total'] += $o->price_pending ? 0 : $o->total();
            } elseif ($o->price_pending) {
                $sums['pending']++;
            }
            if ($o->isSale()) {
                $sums['sales'] += $o->total();
                $sums['sale_orders']++;
                $sums['remaining'] += max(0, $o->balance());
                $sums['overpaid'] += $o->overpaid();
                $s['total'] += $o->total();
                $s['remaining'] += max(0, $o->balance());
                $buckets[$period->bucket($o->created_at)] += $o->total();
            }
            unset($s);
        }

        $brand = Brand::current();
        $labels = $period->buckets();
        $notes = ['المبيعات = إجمالي كل طلب (المنتجات + الشحن − الخصم) لكل طلب سعره معروف ومش ملغي ولا مرتجع. نفس حساب «مبيعات الشهر» في صفحة النهارده.', 'المدفوع = العربون والدفعات ناقص اللي رجع للعميل.'];
        if ($sums['pending']) {
            $notes[] = 'السعر لسه ماتحددش في '.Words::orders($sums['pending']).'، فمش داخل في المبيعات ولا في الباقي.';
        }
        if ($sums['cancelled'] || $sums['returned']) {
            $notes[] = 'الطلب الملغي أو المرتجع ظاهر في الجدول من غير إجمالي ولا باقي، ومش محسوب في المبيعات.'.($sums['dead_paid'] ? ' اللي اتدفع عليهم ولسه مارجعش: '.$brand->money($sums['dead_paid']).'.' : '');
        }
        if ($sums['overpaid']) {
            $notes[] = 'فيه عملاء دفعوا أكتر من إجمالي الطلب، بزيادة '.$brand->money($sums['overpaid']).' على بعض.';
        }

        return new Report('orders', 'تقرير الطلبات', $period->label(), [
            ['label' => 'عدد الطلبات', 'value' => $sums['count'], 'type' => Column::INT],
            ['label' => 'المبيعات', 'value' => $sums['sales'], 'type' => Column::MONEY, 'tone' => 'good', 'hint' => 'من غير الملغي والمرتجع واللي سعره لسه هيتحدد'],
            ['label' => 'متوسط الطلب', 'value' => $sums['sale_orders'] ? (int) round($sums['sales'] / $sums['sale_orders']) : null, 'type' => Column::MONEY],
            ['label' => 'المدفوع', 'value' => $sums['paid'], 'type' => Column::MONEY],
            ['label' => 'الباقي على العملاء', 'value' => $sums['remaining'], 'type' => Column::MONEY],
            ['label' => 'الملغي', 'value' => $sums['cancelled'], 'type' => Column::INT, 'hint' => implode('، ', array_filter([
                $sums['returned'] ? 'والمرتجع '.$sums['returned'] : null, $sums['dead_total'] ? 'كان إجماليهم '.$brand->money($sums['dead_total']) : null,
            ])) ?: null],
        ], [
            new Section('الطلبات', [
                new Column('code', 'الكود', Column::CODE, 12),
                new Column('date', 'التاريخ', Column::DATE, 13),
                new Column('name', 'الاسم', width: 20),
                new Column('phone', 'التليفون', Column::CODE, 15),
                new Column('governorate', 'المحافظة', width: 13),
                new Column('status', 'الحالة', width: 13),
                new Column('payment', 'الدفع', width: 12),
                new Column('total', 'الإجمالي', Column::MONEY, 12, total: true),
                new Column('paid', 'المدفوع', Column::MONEY, 12, total: true),
                new Column('remaining', 'الباقي', Column::MONEY, 12, total: true),
                new Column('items', 'المنتجات', width: 46, pdf: false),
                new Column('shipping', 'الشحن', Column::MONEY, 11, pdf: false),
                new Column('discount', 'الخصم', Column::MONEY, 11, pdf: false),
                new Column('discount_why', 'سبب الخصم', width: 26, pdf: false),
                new Column('address', 'العنوان', width: 38, pdf: false),
                new Column('email', 'الإيميل', Column::CODE, 28, pdf: false),
                new Column('due', 'ميعاد التسليم', Column::DATE, 14, pdf: false),
                new Column('source', 'المصدر', width: 14, pdf: false),
                new Column('notes', 'ملاحظات', width: 38, pdf: false),
            ], LazyCollection::make(function () use ($query) {
                foreach ($query()->with('items')->lazyById(500, 'orders.id', 'id') as $o) {
                    yield self::row($o);
                }
            })),
            new Section('حسب الحالة', [
                new Column('status', 'الحالة', width: 24),
                new Column('count', 'عدد الطلبات', Column::INT, 16, total: true),
                new Column('total', 'الإجمالي', Column::MONEY, 18, total: true),
                new Column('paid', 'المدفوع', Column::MONEY, 18, total: true),
                new Column('remaining', 'الباقي', Column::MONEY, 18, total: true),
            ], self::statusRows($byStatus)),
        ], self::filterLines($filters), [
            'title' => $period->byMonth() ? 'المبيعات بالشهر' : 'المبيعات باليوم',
            'points' => array_map(fn ($key) => ['label' => $labels[$key] ?? $key, 'value' => $buckets[$key]], array_keys($buckets)),
        ], $notes);
    }

    /** @return array<string, mixed> */
    private static function row(Order $o): array
    {
        $sale = $o->isSale();
        $paid = (int) $o->paid;

        return [
            'code' => $o->code,
            'date' => $o->created_at,
            'name' => $o->customer_name,
            'phone' => $o->phone,
            'governorate' => $o->governorate,
            'status' => $o->status->label(),
            'payment' => match (true) {
                ! $o->status->dead() && $o->price_pending => 'السعر لسه',
                $paid <= 0 => 'مادفعش',
                $sale && $o->balance() <= 0 => 'مدفوع كله',
                default => 'دفع جزء',
            },
            'total' => $sale ? $o->total() : null,
            'paid' => $paid,
            'remaining' => $sale ? max(0, $o->balance()) : null,
            'items' => $o->items->map(fn ($i) => $i->name_snapshot.($i->qty > 1 ? ' × '.$i->qty : '').($i->colors ? ' ('.$i->colors.')' : ''))->implode('، '),
            'shipping' => (int) $o->shipping_fee,
            'discount' => (int) $o->discount + $o->offCode(),
            'discount_why' => implode('، ', array_filter([
                $o->discount > 0 ? 'من اللوحة' : null, $o->family_discount > 0 ? 'عائلة المتاجر' : null, $o->monthly_discount > 0 ? $o->monthlyLabel() : null,
            ])) ?: null,
            'address' => $o->address,
            'email' => $o->email,
            'due' => $o->due_date,
            'source' => $o->source->label(),
            'notes' => $o->notes,
        ];
    }

    /** @param array<string, array<string, int>> $byStatus */
    private static function statusRows(array $byStatus): array
    {
        $rows = [];
        foreach (OrderStatus::cases() as $status) {
            if ($s = $byStatus[$status->value] ?? null) {
                $dead = $status->dead();
                $rows[] = ['status' => $status->label(), 'total' => $dead ? null : $s['total'], 'remaining' => $dead ? null : $s['remaining']] + $s;
            }
        }

        return $rows;
    }

    /** @param array<string, string> $f @return list<array{0: string, 1: string}> what was on, as the report prints it */
    public static function filterLines(array $f): array
    {
        return array_values(array_filter([
            ($q = trim($f['q'] ?? '')) !== '' ? ['بحث', '«'.$q.'»'] : null,
            ($s = OrderStatus::tryFrom($f['status'] ?? '')) ? ['الحالة', $s->label()] : null,
            ($s = OrderSource::tryFrom($f['source'] ?? '')) ? ['المصدر', $s->label()] : null,
            isset(OrderFilters::DUE[$f['due'] ?? '']) ? ['التسليم', OrderFilters::DUE[$f['due']]] : null,
            ($f['price'] ?? '') === 'pending' ? ['السعر', OrderFilters::PRICE_PENDING] : null,
        ]));
    }
}
