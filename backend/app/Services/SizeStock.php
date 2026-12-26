<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductSize;
use App\Reports\Words;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The ready pieces of a size (product_sizes.stock). A size with no number is made to order and is never touched here.
 *
 * Each order line says how many it holds now (order_items.stock_taken): null = it never took any, 0 = they went back. So whatever
 * is pressed twice, a piece goes back once. Every method runs inside the transaction of what it belongs to, and a piece leaves by a
 * guarded update, so two orders for the last one cannot both have it.
 */
class SizeStock
{
    /** An order that ended with its pieces back in the shop. «مرتجع لشركة الشحن» is not one: they are still on the road. */
    private const BACK = [OrderStatus::Cancelled, OrderStatus::ReturnReceived];

    /** A new line: takes its pieces, when its size counts them. */
    public function take(OrderItem $item): void
    {
        $size = $this->size($item);
        if ($size !== null && $size->stock !== null) {
            $this->out($size, $item, $item->qty);
            $item->update(['stock_taken' => $item->qty]);
        }
    }

    /** Several lines in one order, always in the same order, so two orders never wait for each other. @param iterable<OrderItem> $items */
    public function takeAll(iterable $items): void
    {
        collect($items)->sortBy('size_id')->each(fn (OrderItem $i) => $this->take($i));
    }

    /** Before one line moves from a size to another: both are held in the order takeAll() goes by. @param list<?int> $ids */
    public function hold(array $ids): void
    {
        ProductSize::withTrashed()->whereIn('id', array_filter($ids))->orderBy('id')->lockForUpdate()->get();
    }

    /** The line lets go of what it holds: it was removed, or its order ended. */
    public function giveBack(OrderItem $item): int
    {
        $n = (int) $item->stock_taken;
        if ($n > 0 && OrderItem::query()->whereKey($item->id)->where('stock_taken', $n)->update(['stock_taken' => 0]) === 1) {
            $item->setAttribute('stock_taken', 0)->syncOriginalAttribute('stock_taken');
            $this->in($item, $n);

            return $n;
        }

        return 0;
    }

    /** The quantity of a line was changed: takes or gives back the difference. */
    public function resize(OrderItem $item): void
    {
        $holds = (int) $item->stock_taken;
        if ($holds === 0 || $holds === $item->qty) {
            return; // made to order, or its order is cancelled and holds nothing
        }
        if ($item->qty > $holds) {
            $size = $this->size($item);
            if ($size === null || $size->stock === null) {
                return; // it is made to order now: the extra ones are made
            }
            $this->out($size, $item, $item->qty - $holds);
        } else {
            $this->in($item, $holds - $item->qty);
        }
        $item->update(['stock_taken' => $item->qty]);
    }

    /** The order's status changed. @return ?string what happened to the pieces, for its history */
    public function moved(Order $order, OrderStatus $from, OrderStatus $to): ?string
    {
        $was = in_array($from, self::BACK, true);
        $is = in_array($to, self::BACK, true);
        if ($was === $is) {
            return null;
        }
        $items = $order->items()->whereNotNull('size_id')->whereNotNull('stock_taken')->orderBy('size_id')->orderBy('id')->lockForUpdate()->get();
        if ($is) {
            $n = $items->sum(fn (OrderItem $i) => $this->giveBack($i));

            return $n > 0 ? 'رجع للمخزون '.Words::pieces($n) : null;
        }
        $items->where('stock_taken', 0)->each(fn (OrderItem $i) => $this->take($i));
        $n = $items->sum('stock_taken');

        return $n > 0 ? 'اتخصم من المخزون '.Words::pieces($n) : null;
    }

    /** The size as it is now, held until the transaction ends. One that was deleted still counts its own pieces. */
    private function size(OrderItem $item): ?ProductSize
    {
        return $item->size_id === null ? null : ProductSize::withTrashed()->lockForUpdate()->find($item->size_id);
    }

    private function out(ProductSize $size, OrderItem $item, int $n): void
    {
        $took = DB::table('product_sizes')->where('id', $size->id)->where('stock', '>=', $n)->decrement('stock', $n);
        if ($took !== 1) {
            $left = (int) $size->stock; // read under the lock: a plain read here could be older than the order that took the last one
            throw ValidationException::withMessages(['size_id' => 'مقاس «'.$size->name_ar.'» من «'.$item->name_snapshot.'» '.($left > 0 ? 'باقي منه '.$left.' بس.' : 'خلص.')]);
        }
        $size->refresh()->moved();
    }

    private function in(OrderItem $item, int $n): void
    {
        // a size that stopped counting its pieces has nothing to add to
        if (DB::table('product_sizes')->where('id', $item->size_id)->whereNotNull('stock')->increment('stock', $n)) {
            ProductSize::withTrashed()->find($item->size_id)?->moved();
        }
    }
}
