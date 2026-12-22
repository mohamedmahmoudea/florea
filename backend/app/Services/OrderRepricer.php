<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Setting;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderRepricer
{
    /**
     * Call after any change to an order's items or discount/shipping.
     * Pass $oldItemsTotal (items total before an item edit) so a deposit that still equals the rule's
     * deposit for the old prices follows the new prices; a hand-edited deposit is kept, up to the new total.
     */
    public function sync(Order $order, ?int $oldItemsTotal = null): void
    {
        DB::transaction(function () use ($order, $oldItemsTotal) {
            $fresh = Order::withMoney()->lockForUpdate()->findOrFail($order->id);
            $pending = $fresh->items()->whereNull('unit_price')->exists();
            $itemsTotal = (int) $fresh->items_total;

            if (! $pending && (int) $fresh->discount + (int) $fresh->family_discount > $itemsTotal + (int) $fresh->shipping_fee) {
                throw ValidationException::withMessages(['discount' => 'الخصم أكبر من إجمالي الطلب.']);
            }

            $update = ['price_pending' => $pending];
            // Only the "unknown price" -> "known price" flip fills the deposit; an edited deposit is never overwritten.
            // The deposit is worked out after the family-of-shops discount, as it was when the order was placed.
            $percent = (int) Setting::current()->deposit_percent;
            $family = (int) $fresh->family_discount;
            if ($fresh->price_pending && ! $pending && (int) $fresh->deposit_due === 0) {
                $update['deposit_due'] = Money::deposit($itemsTotal - $family, $percent);
            } elseif ($oldItemsTotal !== null && $oldItemsTotal !== $itemsTotal
                && (int) $fresh->deposit_due === Money::deposit($oldItemsTotal - $family, $percent)) {
                // Deposit was never hand-edited (it equals the rule for the old prices): follow the new prices.
                $update['deposit_due'] = Money::deposit($itemsTotal - $family, $percent);
            }
            if ($oldItemsTotal !== null && ! $pending && ($update['deposit_due'] ?? (int) $fresh->deposit_due) > $fresh->total()) {
                $update['deposit_due'] = $fresh->total(); // nobody is asked for a deposit above the whole order
            }
            $before = (int) $fresh->deposit_due;
            $fresh->update($update);
            if (isset($update['deposit_due']) && $update['deposit_due'] !== $before) {
                OrderEvent::create([
                    'order_id' => $fresh->id, 'status' => $fresh->status->value, 'at' => now(),
                    'note' => 'اتحدّث العربون المطلوب من '.$before.' لـ '.$update['deposit_due'].' جنيه',
                    'user_id' => auth()->id(),
                ]);
            }
            $order->setRawAttributes(array_merge($order->getAttributes(), $update), false);
        });
    }
}
