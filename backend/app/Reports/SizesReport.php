<?php

namespace App\Reports;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductSize;
use App\Reports\Kit\Column;
use App\Reports\Kit\Report;
use App\Reports\Kit\Section;
use App\Support\Dimensions;
use App\Support\OrderFilters;
use Illuminate\Database\Eloquent\Builder;

/**
 * «المقاسات»: what each size sold, came back, cost and made in the period, and how many of it are left now. The orders and the shares of
 * the discount are the ones of «الأرباح». A size that was deleted, and a special one, are in it only if they were ordered in the period.
 */
final class SizesReport
{
    private const SPECIAL = 'special:';

    public static function make(Period $period): Report
    {
        $rows = self::rows($period);
        $sum = fn (string $key) => array_sum(array_column($rows, $key));
        $notes = [
            'المباع والإيراد والتكلفة والربح من طلبات الفترة اللي مش ملغية ولا مرتجعة وسعرها معروف. الربح = الإيراد − نصيبه من خصم الطلب − التكلفة، ومن غير الشحن.',
            '«رجع» قطع الطلبات اللي اتسجّلت في الفترة وبعدها رجعت، وهي مش في المباع.',
            '«الباقي» الجاهز منه دلوقتي، مش في الفترة. الفاضي معناه إن المقاس بيتعمل بالطلب.',
        ];
        if ($missing = $sum('missing')) {
            $notes[] = Words::pieces($missing).' من غير تكلفة متسجّلة، فهي في المباع والإيراد بس، ومش في التكلفة والربح.';
        }

        return new Report('sizes', 'المقاسات', $period->label(), [
            ['label' => 'مقاسات', 'value' => count($rows), 'type' => Column::INT],
            ['label' => 'قطع اتباعت', 'value' => $sum('sold'), 'type' => Column::INT],
            ['label' => 'الإيراد', 'value' => $sum('revenue'), 'type' => Column::MONEY, 'hint' => 'قبل خصم الطلب ومن غير الشحن'],
            ['label' => 'صافي الربح', 'value' => $sum('sold') > $missing ? $sum('profit') : null, 'type' => Column::MONEY, 'tone' => $sum('profit') < 0 ? 'bad' : 'good', 'hint' => 'للقطع اللي تكلفتها متسجّلة'],
        ], [
            new Section('المقاسات', [
                new Column('product', 'المنتج', width: 28),
                new Column('size', 'المقاس', width: 18),
                new Column('dims', 'الأبعاد', width: 18),
                new Column('price', 'سعره دلوقتي', Column::MONEY, 12),
                new Column('sold', 'اتباع', Column::INT, 8, total: true),
                new Column('returned', 'رجع', Column::INT, 8, total: true),
                new Column('revenue', 'الإيراد', Column::MONEY, 12, total: true),
                new Column('cost', 'التكلفة', Column::MONEY, 12, total: true),
                new Column('profit', 'صافي الربح', Column::MONEY, 12, total: true),
                new Column('left', 'الباقي', Column::INT, 8),
                new Column('state', 'حالته', width: 12, pdf: false),
                new Column('sku', 'كود المقاس', Column::CODE, 16, pdf: false),
                new Column('code', 'كود المنتج', Column::CODE, 24, pdf: false),
            ], $rows),
        ], [], null, $notes);
    }

    /** The rows of the table without adding anything up. */
    public static function count(Period $period): int
    {
        $live = self::live()->pluck('product_sizes.id')->all();
        $ordered = self::lines($period, sold: true)->toBase()->select('order_items.product_id', 'order_items.size_id')
            ->union(self::lines($period, sold: false)->toBase()->select('order_items.product_id', 'order_items.size_id'))->get();

        return count($live) + $ordered->map(self::key(...))->diff($live)->unique()->count();
    }

    /** @return list<array<string, mixed>> best sellers first */
    private static function rows(Period $period): array
    {
        $rows = [];
        foreach (self::live()->with('product')->orderBy('product_sizes.product_id')->orderBy('product_sizes.sort')->get() as $z) {
            $rows[$z->id] = self::about($z);
        }
        $row = function (OrderItem $i) use (&$rows): int|string {
            $key = self::key($i);
            $rows[$key] ??= (($z = $i->size_id ? ProductSize::withTrashed()->with('product')->find($i->size_id) : null) ? self::about($z) : [
                'product' => $i->name_snapshot, 'size' => $i->size['ar'] ?? '', 'dims' => null, 'price' => null, 'left' => null, 'state' => null, 'sku' => null, 'code' => $i->product_id,
            ]) + self::zeros();

            return $key;
        };
        foreach ($rows as &$r) {
            $r += self::zeros();
        }
        unset($r);

        $orders = Order::query()->withMoney()->with('items')->whereHas('items', fn ($q) => $q->whereNotNull('size'));
        SoldItemsReport::scope($orders, $period);
        foreach ($orders->lazyById(500, 'orders.id', 'id') as $order) {
            foreach (ProfitFigures::shares($order) as [$item, $discount]) {
                if (! $item->size) {
                    continue;
                }
                $r = &$rows[$row($item)];
                $revenue = (int) $item->unit_price * $item->qty;
                $r['sold'] += $item->qty;
                $r['revenue'] += $revenue;
                if ($item->unit_cost === null) {
                    $r['missing'] += $item->qty;
                } else {
                    $r['cost'] += $item->unit_cost * $item->qty;
                    $r['profit'] += $revenue - $discount - $item->unit_cost * $item->qty;
                }
                unset($r);
            }
        }
        foreach (self::lines($period, sold: false)->select('order_items.*')->get() as $item) {
            $rows[$row($item)]['returned'] += $item->qty;
        }

        $rows = array_values($rows);
        usort($rows, fn ($a, $b) => [$b['sold'], $b['revenue']] <=> [$a['sold'], $a['revenue']]);

        return $rows;
    }

    /** The sizes on sale by size today. */
    private static function live(): Builder
    {
        return ProductSize::query()->whereHas('product', fn ($q) => $q->where('sizes_on', true)->whereNull('deleted_at'));
    }

    /** The lines with a size in the period's sales, or in what came back of its orders. */
    private static function lines(Period $period, bool $sold): Builder
    {
        $query = OrderItem::query()->join('orders', 'orders.id', '=', 'order_items.order_id')->whereNotNull('order_items.size');
        $sold ? OrderFilters::sales($query) : $query->whereIn('orders.status', [OrderStatus::Returned->value, OrderStatus::ReturnReceived->value]);

        return tap($query, fn (Builder $q) => $period->apply($q));
    }

    /** A special size has no row of its own in the shop: all of a product's are one. */
    private static function key(object $line): int|string
    {
        return $line->size_id !== null ? (int) $line->size_id : self::SPECIAL.$line->product_id;
    }

    /** @return array<string, mixed> */
    private static function about(ProductSize $z): array
    {
        return [
            'product' => $z->product?->name_ar, 'size' => $z->name_ar, 'dims' => Dimensions::text($z->dims()) ?: null,
            'price' => $z->trashed() ? null : $z->salePrice(), 'left' => $z->trashed() ? null : $z->stock,
            'state' => match (true) {
                $z->trashed() => 'ممسوح', ! $z->available => 'موقوف', $z->stock === 0 => 'خلص', default => 'متاح'
            },
            'sku' => $z->sku, 'code' => $z->product_id,
        ];
    }

    /** @return array<string, int> */
    private static function zeros(): array
    {
        return array_fill_keys(['sold', 'returned', 'revenue', 'cost', 'profit', 'missing'], 0);
    }
}
