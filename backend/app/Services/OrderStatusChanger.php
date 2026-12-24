<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\User;
use App\Services\Family\FamilyOffers;
use App\Services\Monthly\MonthlyOffer;
use Illuminate\Support\Facades\DB;

class OrderStatusChanger
{
    public function __construct(private FamilyOffers $family, private OrderMailer $mailer, private MonthlyOffer $monthly) {}

    /** Any status may be set (including going back); every real change is logged. */
    public function change(Order $order, OrderStatus $to, ?User $by, ?string $note = null): void
    {
        $changed = DB::transaction(function () use ($order, $to, $by, $note) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->status === $to) {
                return false;
            }
            $from = $locked->status;
            $locked->update(['status' => $to]);
            OrderEvent::create([
                'order_id' => $locked->id, 'status' => $to->value,
                'at' => now(), 'note' => $note, 'user_id' => $by?->id,
            ]);
            $this->monthly->moved($locked, $from, $to, $by); // a cancelled order gives the month's code back
            $order->status = $to;
            $order->syncOriginalAttribute('status');

            return true;
        });
        if ($changed) {
            $this->mailer->statusChanged($order, $to);
        }
        // a confirmed order may earn its customer a code for a sister shop; a failure there never undoes the status
        rescue(fn () => $this->family->issue($order->id, 'delivered'));
    }
}
