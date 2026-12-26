<?php

namespace App\Services;

use App\Models\DeletedOrder;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes an order for good, whatever its status, and leaves one line of it in «الطلبات المحذوفة». Its pieces, payments, history and
 * codes go with it, so it is out of the sales, the profit, the reports and the customer's account. A code of the month it had used
 * goes back to its customer, and the ready pieces it still held go back to their sizes.
 */
class OrderRemover
{
    public function __construct(private SizeStock $stock) {}

    public function remove(Order $order, ?User $by, ?string $reason = null): DeletedOrder
    {
        return DB::transaction(function () use ($order, $by, $reason) {
            $o = Order::query()->withMoney()->with('items')->lockForUpdate()->findOrFail($order->id);
            $line = DeletedOrder::create([
                'code' => (string) $o->code, 'customer_name' => $o->customer_name, 'phone' => $o->phone, 'status' => $o->status,
                'total' => $o->price_pending ? null : $o->total(), 'paid' => (int) $o->paid,
                'items' => $o->items->map(fn (OrderItem $i) => ['name' => $i->fullName(), 'qty' => (int) $i->qty, 'unit_price' => $i->unit_price])->all(),
                'reason' => trim((string) $reason) ?: null, 'ordered_at' => $o->created_at, 'user_id' => $by?->id,
            ]);
            $photos = $o->items->pluck('photo_path')->filter()->unique()->values();
            $o->items->sortBy('size_id')->each(fn (OrderItem $i) => $this->stock->giveBack($i));
            $o->delete();
            DB::afterCommit(fn () => $photos->each(fn (string $name) => rescue(function () use ($name) {
                if (! OrderItem::query()->where('photo_path', $name)->exists()) {
                    Storage::disk('local')->delete('order-photos/'.$name);
                }
            })));

            return $line;
        });
    }
}
