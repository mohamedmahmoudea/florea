<?php

namespace App\Reports;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Support\OrderFilters;

/**
 * The shop's profit, worked out in one place for the «الأرباح» page and its PDF and Excel files.
 *
 * - The orders are the ones behind «مبيعات الشهر» (OrderFilters::sales): not cancelled or returned, price known, by the day they were placed.
 * - Net profit = the pieces' price − the order's discounts − the pieces' cost. Shipping goes to the courier, so it is in neither side.
 * - The cost is the copy kept on the order item. A piece without one is left out whole (its price and its share of the discount too),
 *   and is counted in `missing`, so the profit is never a guess.
 * - An order's discount (the typed one and the one of a code: the family of shops' or the month's) is shared between its pieces by their price.
 */
final class ProfitFigures
{
    /** @var array<string, int> orders, sales (whole orders, as the Today card), new_orders, new_sales, pieces, revenue, discount, cost, missing, missing_revenue */
    public array $totals;

    /** @var array<string, array<string, int>> by day or month, only those with sales: orders, pieces, revenue, discount, cost, missing */
    public array $buckets = [];

    /** @var array<string, array<string, int|string|null>> the pieces with a cost: id, name, pieces, revenue, discount, cost; most profit first */
    public array $products = [];

    /** @var array<string, array<string, int|string|null>> the pieces without one: id, name, pieces, revenue; most money first */
    public array $missing = [];

    public function __construct(public readonly Period $period)
    {
        $this->totals = array_fill_keys(['orders', 'sales', 'new_orders', 'new_sales', 'pieces', 'revenue', 'discount', 'cost', 'missing', 'missing_revenue'], 0);

        $query = Order::query()->withMoney()->with('items');
        OrderFilters::sales($query);
        $period->apply($query);
        foreach ($query->lazyById(500, 'orders.id', 'id') as $order) {
            $this->add($order);
        }

        $names = Product::withTrashed()->whereIn('id', array_filter(array_merge(array_column($this->products, 'id'), array_column($this->missing, 'id'))))->pluck('name_ar', 'id');
        foreach (['products', 'missing'] as $list) {
            foreach ($this->{$list} as &$row) {
                $row['name'] = $names[$row['id']] ?? $row['name'];
            }
            unset($row);
        }
        uasort($this->products, fn ($a, $b) => self::profit($b) <=> self::profit($a));
        uasort($this->missing, fn ($a, $b) => $b['revenue'] <=> $a['revenue']);
        ksort($this->buckets);
    }

    /** Net profit of the totals, a day or a product; null while nothing in it has a cost. @param array<string, mixed> $row */
    public static function profit(array $row): ?int
    {
        return $row['pieces'] > 0 ? $row['revenue'] - $row['discount'] - $row['cost'] : null;
    }

    /** Out of what the customer paid for the pieces (after the discount). @param array<string, mixed> $row */
    public static function margin(array $row): ?float
    {
        $net = $row['revenue'] - $row['discount'];

        return $row['pieces'] > 0 && $net > 0 ? round(self::profit($row) / $net * 100, 1) : null;
    }

    /** The definition, printed under the report and on the page. @return list<string> */
    public function notes(): array
    {
        $t = $this->totals;
        $notes = [
            'صافي الربح = سعر القطع − الخصم − التكلفة، لكل طلب مش ملغي ولا مرتجع وسعره معروف، بيوم تسجيل الطلب. الشحن مش داخل في الحساب لأنه بيروح لشركة الشحن.',
            'التكلفة هي اللي كانت متسجّلة على المنتج وقت الطلب (أو اللي كتبتها على البند نفسه)، فتغييرها بعد كده مابيغيّرش ربح قديم.',
        ];
        if ($t['missing']) {
            $notes[] = 'برّه الحساب: '.Words::pieces($t['missing']).' من غير تكلفة متسجّلة، بيعها '.Kit\Brand::current()->money($t['missing_revenue']).'.';
        }
        if ($t['new_orders']) {
            $notes[] = 'الأرقام فيها '.Words::orders($t['new_orders']).' لسه «'.OrderStatus::New->label().'» والعربون مااتدفعش، بإجمالي '.Kit\Brand::current()->money($t['new_sales']).'. لو اتلغى طلب منهم بيخرج من الحساب لوحده.';
        }

        return $notes;
    }

    private function add(Order $order): void
    {
        $bucket = $this->period->bucket($order->created_at);
        $this->buckets[$bucket] ??= array_fill_keys(['orders', 'pieces', 'revenue', 'discount', 'cost', 'missing'], 0);
        $day = &$this->buckets[$bucket];
        $day['orders']++;
        $this->totals['orders']++;
        $this->totals['sales'] += $order->total();
        if ($order->status === OrderStatus::New) {
            $this->totals['new_orders']++;
            $this->totals['new_sales'] += $order->total();
        }

        foreach (self::shares($order) as [$item, $discount]) {
            $revenue = (int) $item->unit_price * $item->qty;
            // custom gifts are one line together; a product that is gone from the table keeps the name it was ordered with
            $key = $item->product_id ?? ($item->kind === 'custom' ? 'custom' : 'gone:'.$item->name_snapshot);
            $name = $item->kind === 'custom' ? 'هدايا مخصوصة' : $item->name_snapshot;

            if ($item->unit_cost === null) {
                $this->missing[$key] ??= ['id' => $item->product_id, 'name' => $name, 'pieces' => 0, 'revenue' => 0];
                $this->missing[$key]['pieces'] += $item->qty;
                $this->missing[$key]['revenue'] += $revenue;
                $this->totals['missing'] += $item->qty;
                $this->totals['missing_revenue'] += $revenue;
                $day['missing'] += $item->qty;

                continue;
            }
            $this->products[$key] ??= ['id' => $item->product_id, 'name' => $name, 'pieces' => 0, 'revenue' => 0, 'discount' => 0, 'cost' => 0];
            foreach (['pieces' => $item->qty, 'revenue' => $revenue, 'discount' => $discount, 'cost' => $item->unit_cost * $item->qty] as $k => $v) {
                $this->products[$key][$k] += $v;
                $this->totals[$k] += $v;
                $day[$k] += $v;
            }
        }
    }

    /** Each item with its share of the order's discounts, in whole pounds that add up to exactly the discount. @return list<array{0: OrderItem, 1: int}> */
    public static function shares(Order $order): array
    {
        $discount = (int) $order->discount + $order->offCode();
        $total = (int) $order->items_total;
        $out = [];
        $sum = $given = 0;
        foreach ($order->items as $item) {
            $sum += (int) $item->unit_price * $item->qty;
            // when every piece is free the discount is off the shipping: the first piece carries it, so nothing is lost
            $upTo = $total > 0 ? intdiv($discount * $sum, $total) : $discount;
            $out[] = [$item, $upTo - $given];
            $given = $upTo;
        }

        return $out;
    }
}
