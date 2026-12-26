<?php

namespace App\Reports;

use App\Models\Category;
use App\Models\OrderItem;
use App\Models\Product;
use App\Reports\Kit\Brand;
use App\Reports\Kit\Column;
use App\Reports\Kit\Report;
use App\Reports\Kit\Section;
use App\Support\OrderFilters;
use App\Support\ProductNeeds;
use App\Support\ProductSearch;
use Illuminate\Support\Collection;

/** «تقرير المنتجات»: prices today, and what each piece sold in the period, best sellers first. A product in sizes is one row at its lowest price; its sizes are in SizesReport. */
final class ProductsReport
{
    /** @param array<string, string> $filters cat, discount (on|off), need, q: as the products page filters, its search box included */
    public static function make(Period $period, array $filters): Report
    {
        $cat = $filters['cat'] ?? '';
        $discount = $filters['discount'] ?? '';
        $words = ProductSearch::words($filters['q'] ?? '');
        $need = ProductNeeds::has($filters['need'] ?? '') ? $filters['need'] : '';
        $sold = self::sold($period);

        $products = Product::withTrashed()->with(['category', 'sizes'])
            ->when($need !== '', fn ($q) => $q->whereIn('id', tap(Product::query()->select('id'), fn ($w) => ProductNeeds::apply($w, $need))))
            ->orderBy('sort')->orderBy('id')->get()
            ->filter(fn (Product $p) => (! $p->trashed() || isset($sold[$p->id]))
                && ($cat === '' || $p->category_id === $cat)
                && ($discount === '' || ($p->struckPrice() !== null) === ($discount === 'on'))
                && ProductSearch::matches($p, $words));

        $rows = $products->map(fn (Product $p) => [
            'name' => $p->name_ar.($p->trashed() ? ' (ممسوح)' : ''),
            'code' => $p->id,
            'category' => $p->category?->name_ar,
            'price' => $p->struckPrice() ?? $p->salePrice(),
            'sale' => $p->salePrice(),
            'sold' => (int) ($sold[$p->id]->qty ?? 0),
            'revenue' => (int) ($sold[$p->id]->revenue ?? 0),
            'state' => $p->trashed() ? 'ممسوح' : ($p->visible ? 'ظاهر' : 'مخفي'),
        ])->sortBy([['sold', 'desc'], ['revenue', 'desc']])->values();

        $custom = $cat === '' && $discount === '' && $need === '' && $words === [] ? ($sold[''] ?? null) : null;
        $notes = ['«اتباع» و«الإيراد» من طلبات الفترة اللي مش ملغية ولا مرتجعة وسعرها معروف. الإيراد = سعر القطعة وقت الطلب × الكمية، قبل خصم الطلب ومن غير الشحن.', 'السعر قبل وبعد الخصم هو السعر اللي على الموقع النهارده.'];
        if ($custom) {
            $notes[] = 'الهدايا المخصوصة مش منتج في القايمة، فمش في الجدول: '.Words::pieces((int) $custom->qty).' بـ '.Brand::current()->money((int) $custom->revenue).' في الفترة دي.';
        }

        $categories = Category::query()->pluck('name_ar', 'id');

        return new Report('products', 'تقرير المنتجات', $period->label(), [
            ['label' => 'المنتجات', 'value' => $rows->count(), 'type' => Column::INT],
            ['label' => 'قطع اتباعت', 'value' => $rows->sum('sold'), 'type' => Column::INT],
            ['label' => 'الإيراد', 'value' => $rows->sum('revenue'), 'type' => Column::MONEY, 'tone' => 'good', 'hint' => 'قبل خصم الطلب ومن غير الشحن'],
            ['label' => 'ما اتباعش منها حاجة', 'value' => $rows->where('sold', 0)->count(), 'type' => Column::INT, 'hint' => 'في الفترة دي'],
        ], [
            new Section('المنتجات', [
                new Column('name', 'المنتج', width: 34),
                new Column('code', 'الكود', Column::CODE, 24),
                new Column('category', 'الفئة', width: 18),
                new Column('price', 'السعر', Column::MONEY, 11),
                new Column('sale', 'بعد الخصم', Column::MONEY, 12),
                new Column('sold', 'اتباع', Column::INT, 10, total: true),
                new Column('revenue', 'الإيراد', Column::MONEY, 13, total: true),
                new Column('state', 'في المتجر', width: 12, pdf: false),
            ], $rows->all()),
        ], array_values(array_filter([
            $cat !== '' ? ['الفئة', $categories[$cat] ?? $cat] : null,
            $discount !== '' ? ['الخصم', $discount === 'on' ? 'عليها خصم' : 'من غير خصم'] : null,
            $need !== '' ? ['ناقصها', ProductNeeds::LABELS[$need]] : null,
            $words !== [] ? ['بحث', '«'.trim($filters['q']).'»'] : null,
        ])), null, $notes);
    }

    /** Pieces and money per product id from the period's sales; '' is the custom gifts. @return Collection<string, OrderItem> */
    private static function sold(Period $period): Collection
    {
        $query = OrderItem::query()->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->selectRaw("COALESCE(order_items.product_id, '') as pid, SUM(order_items.qty) as qty, SUM(order_items.unit_price * order_items.qty) as revenue")
            ->groupBy('pid');
        OrderFilters::sales($query);
        $period->apply($query);

        return $query->get()->keyBy('pid');
    }
}
