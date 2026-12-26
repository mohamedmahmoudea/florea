<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Payment;
use App\Models\User;
use App\Services\Family\FamilyOffers;
use App\Services\Monthly\MonthlyOffer;
use App\Support\Fmt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderStatusChanger
{
    public function __construct(private FamilyOffers $family, private OrderMailer $mailer, private MonthlyOffer $monthly, private SizeStock $stock) {}

    /** How the rest of the money reaches the shop when nobody recorded it by hand. */
    public const COLLECTED_BY = 'شركة الشحن';

    /** Any status may be set (including going back); every real change is logged. */
    public function change(Order $order, OrderStatus $to, ?User $by, ?string $note = null): void
    {
        $changed = DB::transaction(function () use ($order, $to, $by, $note) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->status === $to) {
                return false;
            }
            $from = $locked->status;
            $note = implode(' · ', array_filter([$note, $this->money($locked, $to, $by), $this->stock->moved($locked, $from, $to)]));
            $locked->update(['status' => $to]);
            foreach (mb_str_split($note, 250) ?: [null] as $part) { // the column holds 255: a long one goes on in the next line, whole
                OrderEvent::create([
                    'order_id' => $locked->id, 'status' => $to->value,
                    'at' => now(), 'note' => $part, 'user_id' => $by?->id,
                ]);
            }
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

    /**
     * «تم التحصيل» means the shop has all of the order's money, so what was still left is recorded as a payment. Stepping back out of
     * it, also by way of a return marked by mistake, takes that payment away again. A return or a cancel after it keeps the payment: the money did come in, and giving it back is
     * a refund the owner records.
     *
     * @return ?string what was done, for the order's history
     */
    private function money(Order $order, OrderStatus $to, ?User $by): ?string
    {
        if ($to === OrderStatus::Collected) {
            if ($order->price_pending) {
                throw ValidationException::withMessages(['status' => 'حدد سعر الطلب الأول، وبعدها سجّل إنه اتحصّل.']);
            }
            $left = Order::withMoney()->findOrFail($order->id)->balance();
            if ($left <= 0) {
                return null;
            }
            Payment::create([
                'order_id' => $order->id, 'amount' => $left, 'kind' => 'balance', 'method' => self::COLLECTED_BY,
                'paid_at' => now()->toDateString(), 'note' => 'اتسجّل مع «تم التحصيل»', 'user_id' => $by?->id, 'by_collect' => true,
            ]);

            return 'اتسجّل باقي المبلغ '.Fmt::money($left);
        }
        if (! $to->dead()) {
            $mine = Payment::query()->where('order_id', $order->id)->where('by_collect', true);
            $amount = (int) $mine->sum('amount');
            // a refund already given out of it: taking it away would leave the order below zero
            if ($amount > 0 && $amount <= (int) Order::withMoney()->findOrFail($order->id)->paid) {
                $mine->delete();

                return 'اتشال باقي المبلغ اللي كان اتسجّل مع التحصيل '.Fmt::money($amount);
            }
        }

        return null;
    }
}
