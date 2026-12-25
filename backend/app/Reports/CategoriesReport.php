<?php

namespace App\Reports;

use App\Models\Category;
use App\Models\OrderItem;
use App\Models\Product;
use App\Reports\Kit\Column;
use App\Reports\Kit\Report;
use App\Reports\Kit\Section;

/** «الفئات»: what is in each category, and what it sold in the period. */
final class CategoriesReport
{
    public static function make(Period $period): Report
    {
        $products = Product::query()->selectRaw('category_id, COUNT(*) as n, SUM(CASE WHEN visible THEN 1 ELSE 0 END) as shown')->groupBy('category_id')->toBase()->get()->keyBy('category_id');
        // '' is what belongs to no category: the custom gifts
        $sold = OrderItem::query()->join('orders', 'orders.id', '=', 'order_items.order_id')->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->selectRaw("COALESCE(products.category_id, '') as cat, SUM(order_items.qty) as qty, SUM(order_items.unit_price * order_items.qty) as revenue")->groupBy('cat');
        SoldItemsReport::scope($sold, $period);
        $sold = $sold->toBase()->get()->keyBy('cat');

        $row = fn (string $id, array $about) => $about + ['sold' => (int) ($sold[$id]->qty ?? 0), 'revenue' => (int) ($sold[$id]->revenue ?? 0)];
        $rows = Category::query()->orderBy('sort')->orderBy('id')->get()->map(fn (Category $c) => $row($c->id, [
            'name' => $c->name_ar,
            'code' => $c->id,
            'state' => $c->visible ? 'ظاهرة' : 'مخفية',
            'products' => (int) ($products[$c->id]->n ?? 0),
            'shown' => (int) ($products[$c->id]->shown ?? 0),
        ]))->toBase();
        $count = $rows->count();
        if (isset($sold[''])) {
            $rows->push($row('', ['name' => 'هدايا مخصوصة (برّه الفئات)', 'code' => null, 'state' => null, 'products' => null, 'shown' => null]));
        }
        $revenue = $rows->sum('revenue');
        $rows = $rows->map(fn ($r) => $r + ['share' => $revenue > 0 ? round($r['revenue'] / $revenue * 100, 1) : null]);

        return new Report('categories', 'الفئات', $period->label(), [
            ['label' => 'الفئات', 'value' => $count, 'type' => Column::INT],
            ['label' => 'المنتجات', 'value' => $rows->sum('products'), 'type' => Column::INT, 'hint' => $rows->sum('shown').' ظاهر'],
            ['label' => 'قطع اتباعت', 'value' => $rows->sum('sold'), 'type' => Column::INT],
            ['label' => 'الإيراد', 'value' => $revenue, 'type' => Column::MONEY, 'tone' => 'good', 'hint' => 'قبل خصم الطلب ومن غير الشحن'],
        ], [
            new Section('الفئات', [
                new Column('name', 'الفئة', width: 28),
                new Column('state', 'في المتجر', width: 12),
                new Column('products', 'منتجات', Column::INT, 12, total: true),
                new Column('shown', 'ظاهر منها', Column::INT, 12, total: true),
                new Column('sold', 'اتباع', Column::INT, 11, total: true),
                new Column('revenue', 'الإيراد', Column::MONEY, 14, total: true),
                new Column('share', 'من الإيراد', Column::PERCENT, 13),
                new Column('code', 'الكود', Column::CODE, 20, pdf: false),
            ], $rows->all()),
        ], [], null, ['«اتباع» و«الإيراد» من طلبات الفترة اللي مش ملغية ولا مرتجعة وسعرها معروف، بفئة المنتج النهارده. الإيراد = سعر القطعة وقت الطلب × العدد.']);
    }
}
