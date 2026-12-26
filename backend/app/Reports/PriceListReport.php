<?php

namespace App\Reports;

use App\Models\Product;
use App\Models\ProductSize;
use App\Reports\Kit\Column;
use App\Reports\Kit\Report;
use App\Reports\Kit\Section;

/** «قائمة الأسعار»: every product as it is now, in the store's own order; one sold in sizes has a row for each. */
final class PriceListReport
{
    public static function make(): Report
    {
        $lines = Product::query()->with(['category', 'sizes'])->orderBy('sort')->orderBy('id')->get()
            ->flatMap(fn (Product $p) => $p->sized() ? $p->sizes->map(fn (ProductSize $z) => [$p, $z]) : [[$p, null]]);
        $rows = $lines->map(function (array $line) {
            [$p, $z] = $line;
            $sale = ($z ?? $p)->salePrice();
            $cost = $z ? $z->unitCost() : $p->cost;

            return [
                'name' => $p->name_ar.($z ? ' - '.$z->name_ar : ''),
                'code' => $p->id,
                'category' => $p->category?->name_ar,
                'price' => ($z ?? $p)->struckPrice() ?? $sale,
                'sale' => $sale,
                'state' => $p->visible ? ($p->category?->visible ? 'ظاهر' : 'فئته مخفية') : 'مخفي',
                'cost' => $cost,
                'profit' => $cost === null ? null : $sale - $cost,
                'margin' => Product::marginOf($sale, $cost),
                'lead' => $z ? $z->leadDays() : (int) $p->lead_days,
                'name_en' => $p->name_en.($z ? ' - '.($z->name_en ?: $z->name_ar) : ''),
            ];
        });
        $known = $rows->whereNotNull('cost');

        return new Report('prices', 'قائمة الأسعار', 'الأسعار النهارده', [
            ['label' => 'المنتجات', 'value' => $rows->unique('code')->count(), 'type' => Column::INT, 'hint' => $rows->where('state', 'ظاهر')->unique('code')->count().' ظاهر في المتجر'],
            ['label' => 'عليها خصم', 'value' => $rows->filter(fn ($r) => $r['price'] > $r['sale'])->count(), 'type' => Column::INT],
            ['label' => 'من غير تكلفة', 'value' => $rows->count() - $known->count(), 'type' => Column::INT],
            ['label' => 'متوسط الهامش', 'value' => $known->isEmpty() ? null : round((float) $known->avg('margin'), 1), 'type' => Column::PERCENT, 'hint' => 'للمنتجات اللي ليها تكلفة'],
        ], [
            new Section('قائمة الأسعار', [
                new Column('name', 'المنتج', width: 34),
                new Column('code', 'الكود', Column::CODE, 24),
                new Column('category', 'الفئة', width: 18),
                new Column('price', 'السعر', Column::MONEY, 11),
                new Column('sale', 'بعد الخصم', Column::MONEY, 12),
                new Column('cost', 'التكلفة', Column::MONEY, 12),
                new Column('margin', 'الهامش', Column::PERCENT, 11),
                new Column('state', 'في المتجر', width: 13),
                new Column('profit', 'ربح القطعة', Column::MONEY, 13, pdf: false),
                new Column('lead', 'أيام التجهيز', Column::INT, 13, pdf: false),
                new Column('name_en', 'الاسم بالإنجليزي', Column::CODE, 34, pdf: false),
            ], $rows->all()),
        ], [], null, [
            'السعر و«بعد الخصم» هما اللي على الموقع النهارده. «بعد الخصم» هو اللي العميل بيدفعه، والهامش محسوب منه.',
            'القائمة فيها تكلفتك، فخليها معاك إنت.',
        ]);
    }
}
