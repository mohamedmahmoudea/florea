<?php

namespace App\Reports;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Reports\Kit\Column;
use App\Reports\Kit\Report;
use App\Reports\Kit\Section;
use App\Support\Today;
use Illuminate\Support\Collection;

/** «تجهيز الطلبات»: every piece still to be made, added up, and below it what is due when. Always as it is now. */
final class PrepareReport
{
    /** Placed and not made yet: a «جاهز» order is done, and waits in «كشف الشحن والتحصيل». */
    public const OPEN = [OrderStatus::New, OrderStatus::DepositPaid, OrderStatus::InProgress];

    /** Rush first, then the nearest day. @return Collection<int, Order> */
    private static function orders(): Collection
    {
        return Order::query()->whereIn('status', self::OPEN)->with('items')
            ->orderByDesc('rush')->orderBy('due_date')->orderBy('id')->get();
    }

    /** The same piece in the same size and colours is one row, wherever it was ordered. @return list<array<string, mixed>> */
    public static function rows(?Collection $orders = null): array
    {
        $rows = [];
        foreach ($orders ?? self::orders() as $o) {
            foreach ($o->items as $i) {
                $colors = $i->colorsLine();
                $name = self::name($i);
                $row = &$rows[($i->product_id ?? 'custom:'.$i->name_snapshot).'|'.($i->size ? $i->size_id.$name : '').'|'.$colors];
                $row ??= ['product' => $name, 'colors' => $colors, 'qty' => 0, 'sure' => 0, 'waiting' => 0, 'due' => $o->due_date, 'rush' => null, 'codes' => []];
                $row['qty'] += $i->qty;
                $row[$o->status === OrderStatus::New ? 'waiting' : 'sure'] += $i->qty;
                $row['due'] = min($row['due'], $o->due_date);
                $row['rush'] = $o->rush ? 'مستعجل' : $row['rush'];
                $row['codes'][$o->code] = $o->code;
                unset($row);
            }
        }
        $rows = array_map(fn ($r) => ['codes' => implode('، ', $r['codes'])] + $r, array_values($rows));
        usort($rows, fn ($a, $b) => [$a['rush'] === null, $a['due'], $a['product'], $a['colors']] <=> [$b['rush'] === null, $b['due'], $b['product'], $b['colors']]);

        return $rows;
    }

    public static function make(): Report
    {
        $orders = self::orders();
        $rows = self::rows($orders);
        $today = Today::date();
        $late = $orders->filter(fn (Order $o) => $o->due_date->toDateString() < $today->toDateString())->count();

        return new Report('prepare', 'تجهيز الطلبات', Period::current(), [
            ['label' => 'طلبات لسه ماجهزتش', 'value' => $orders->count(), 'type' => Column::INT],
            ['label' => 'قطع مطلوبة', 'value' => array_sum(array_column($rows, 'qty')), 'type' => Column::INT],
            ['label' => 'منها مؤكد', 'value' => array_sum(array_column($rows, 'sure')), 'type' => Column::INT, 'hint' => 'عربونها اتدفع'],
            ['label' => 'طلبات مستعجلة', 'value' => $orders->where('rush', true)->count(), 'type' => Column::INT],
            ['label' => 'ميعادها عدّى', 'value' => $late, 'type' => Column::INT, 'tone' => $late ? 'bad' : 'good'],
        ], [
            new Section('القطع المطلوبة', [
                new Column('product', 'المنتج', width: 28),
                new Column('colors', 'الألوان', width: 18),
                new Column('qty', 'المطلوب', Column::INT, 9, total: true),
                new Column('sure', 'مؤكد', Column::INT, 8, total: true),
                new Column('waiting', 'لسه متأكدش', Column::INT, 10, total: true),
                new Column('due', 'أقرب ميعاد', Column::DATE, 12),
                new Column('rush', 'مستعجل', width: 10),
                new Column('codes', 'الطلبات', width: 24, most: 40),
            ], $rows),
            new Section('المواعيد', [
                new Column('due', 'التسليم يوم', Column::DATE, 12),
                new Column('rush', 'مستعجل', width: 10),
                new Column('code', 'الطلب', Column::CODE, 11),
                new Column('name', 'العميل', width: 17),
                new Column('status', 'الحالة', width: 13),
                new Column('pieces', 'القطع', Column::INT, 7, total: true),
                new Column('items', 'المطلوب فيه', width: 44),
                new Column('wanted', 'العميل طلبه يوم', Column::DATE, 13, pdf: false),
                new Column('notes', 'ملاحظات', width: 30, pdf: false),
            ], $orders->map(fn (Order $o) => [
                'due' => $o->due_date,
                'rush' => $o->rush ? 'مستعجل' : null,
                'code' => $o->code,
                'name' => $o->customer_name,
                'status' => $o->status->label(),
                'pieces' => (int) $o->items->sum('qty'),
                'items' => $o->items->map(self::piece(...))->implode('، '),
                'wanted' => $o->wanted_date,
                'notes' => $o->notes,
            ])->all()),
        ], [], null, [
            'القطع دي من الطلبات الجديدة واللي عربونها اتدفع واللي بتتعمل. الطلب الجاهز بيتنقل لـ «كشف الشحن والتحصيل».',
            'المستعجل الأول، وبعده الأقرب ميعاد.',
        ]);
    }

    /** The piece, its size, and what was written with a special one: whoever makes it needs all three. */
    private static function name(OrderItem $i): string
    {
        return $i->fullName().(($notes = $i->sizeNotes()) !== '' ? ' - ملاحظات المقاس: '.$notes : '');
    }

    /** «بوكيه توليب × 2 (وردي) كارت: «…» + صورة»: all it takes to make it. */
    private static function piece(OrderItem $i): string
    {
        $colors = $i->colorsLine();

        return self::name($i).($i->qty > 1 ? ' × '.$i->qty : '').($colors !== '' ? ' ('.$colors.')' : '')
            .(! empty($i->spec['occ']) ? ' - '.$i->spec['occ'] : '')
            .($i->card_text ? ' - كارت: «'.$i->card_text.'»' : '').($i->photo_path ? ' - معاه صورة' : '');
    }
}
