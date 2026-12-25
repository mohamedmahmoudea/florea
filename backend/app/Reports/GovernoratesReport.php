<?php

namespace App\Reports;

use App\Models\Order;
use App\Models\OrderItem;
use App\Reports\Kit\Column;
use App\Reports\Kit\Report;
use App\Reports\Kit\Section;
use App\Support\OrderFilters;
use Illuminate\Support\Facades\DB;

/** «المبيعات بالمحافظة»: the same sales as the orders report, by where they went. */
final class GovernoratesReport
{
    public static function make(Period $period): Report
    {
        $orders = Order::query()->withMoney()->selectSub(
            OrderItem::query()->selectRaw('COALESCE(SUM(qty), 0)')->whereColumn('order_items.order_id', 'orders.id')->toBase(), 'pieces'
        );
        OrderFilters::sales($orders);
        $period->apply($orders);
        $found = DB::query()->fromSub($orders, 'o')->groupBy('o.governorate')
            ->selectRaw('o.governorate as governorate, COUNT(*) as orders, SUM(o.pieces) as pieces, SUM(o.items_total + o.shipping_fee - o.discount - o.family_discount - o.monthly_discount) as sales')
            ->orderByDesc('sales')->orderBy('governorate')->get();

        $sales = (int) $found->sum('sales');
        $rows = $found->map(fn ($r) => [
            'governorate' => $r->governorate,
            'orders' => (int) $r->orders,
            'pieces' => (int) $r->pieces,
            'sales' => (int) $r->sales,
            'share' => $sales > 0 ? round($r->sales / $sales * 100, 1) : null,
            'average' => (int) round($r->sales / $r->orders),
        ])->all();
        $first = $rows[0] ?? null;

        return new Report('governorates', 'المبيعات بالمحافظة', $period->label(), [
            ['label' => 'المحافظات', 'value' => count($rows), 'type' => Column::INT, 'hint' => 'اللي طلبت في الفترة دي'],
            ['label' => 'الطلبات', 'value' => (int) $found->sum('orders'), 'type' => Column::INT],
            ['label' => 'المبيعات', 'value' => $sales, 'type' => Column::MONEY, 'tone' => 'good', 'hint' => 'من غير الملغي والمرتجع واللي سعره لسه هيتحدد'],
            ['label' => 'أعلى محافظة', 'value' => $first['governorate'] ?? null, 'hint' => $first && $first['share'] !== null ? $first['share'].'% من المبيعات' : null],
        ], [
            new Section('المبيعات بالمحافظة', [
                new Column('governorate', 'المحافظة', width: 22),
                new Column('orders', 'طلبات', Column::INT, 12, total: true),
                new Column('pieces', 'قطع', Column::INT, 12, total: true),
                new Column('sales', 'المبيعات', Column::MONEY, 16, total: true),
                new Column('share', 'من المبيعات', Column::PERCENT, 14),
                new Column('average', 'متوسط الطلب', Column::MONEY, 15),
            ], $rows),
        ], [], null, ['المبيعات = إجمالي كل طلب (المنتجات + الشحن − الخصم) لكل طلب سعره معروف ومش ملغي ولا مرتجع. نفس حساب تقرير الطلبات.']);
    }
}
