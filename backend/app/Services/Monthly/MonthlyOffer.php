<?php

namespace App\Services\Monthly;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\MonthlyRedemption;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Setting;
use App\Models\User;
use App\Support\MonthlyCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * The month's code at the moment it matters: on an order (confirm, redeem), when the order is cancelled or comes back (moved), and
 * as its owner sees it in the account (state). The browser only shows; every number here is worked out again.
 */
class MonthlyOffer
{
    /** The same words whatever the reason, so a guesser learns nothing. The account itself says why (state). */
    public const REFUSED = 'كود الخصم الشهري مش متاح للطلب ده. راجع الإجمالي وأكّد الطلب تاني.';

    public const SIGN_IN = 'سجّل دخول بحسابك عشان تستخدم كود الخصم الشهري.';

    public const ONE_CODE = 'ينفع كود خصم واحد بس لكل طلب.';

    public const CHANGED = 'الخصم أو السعر اتغيّر وإنت بتطلب. راجع الإجمالي الجديد وأكّد الطلب تاني.';

    public static function refused(string $why = self::REFUSED): ValidationException
    {
        return ValidationException::withMessages(['monthly_code' => $why]);
    }

    /**
     * Inside the transaction that saves the order. A code that is no longer good, or numbers that are not the ones the customer saw,
     * stop the order: nothing is saved at another total.
     *
     * @param  array{code: string, items_total: int, discount: int}  $sent
     * @return array{month: string, code: string, amount: int}
     */
    public function confirm(array $sent, int $itemsTotal, ?Customer $account, Setting $setting): array
    {
        if ($account === null) {
            throw self::refused(self::SIGN_IN);
        }
        $s = MonthlyCode::on($setting) ?? throw self::refused();
        $term = MonthlyCode::term($s);
        if (! $term['open'] || strtoupper(trim($sent['code'])) !== $term['code'] || $this->used($account, $term['month'])) {
            throw self::refused();
        }
        $amount = MonthlyCode::discount($term, $itemsTotal);
        if ((int) $sent['items_total'] !== $itemsTotal || ($amount !== null && (int) $sent['discount'] !== $amount)) {
            throw ValidationException::withMessages(['monthly_total' => self::CHANGED]);
        }

        return ['month' => $term['month'], 'code' => $term['code'], 'amount' => $amount ?? throw self::refused()];
    }

    /** Uses it up, in the order's own transaction. Two orders at once: the unique pair lets one through (OrderPlacer::place answers the other). */
    public function redeem(array $benefit, Order $order): void
    {
        MonthlyRedemption::create(['customer_id' => $order->customer_id, 'month' => $benefit['month'], 'order_id' => $order->id, 'amount' => $benefit['amount']]);
    }

    /**
     * An order cancelled gives the code back while its month is running. One that comes back takes it again if it is still there;
     * if not, the customer keeps the discount he was promised and the order's history says so. Called in the status change's transaction.
     */
    public function moved(Order $order, OrderStatus $from, OrderStatus $to, ?User $by): void
    {
        if ((int) $order->monthly_discount === 0 || $order->customer_id === null || ! $order->monthly_month) {
            return;
        }
        $running = $order->monthly_month === MonthlyCode::month();
        if ($to === OrderStatus::Cancelled) {
            if ($running && MonthlyRedemption::query()->where('order_id', $order->id)->delete()) {
                $this->note($order, $to, 'كود الخصم الشهري رجع لصاحب الحساب، ويقدر يستخدمه تاني الشهر ده', $by);
            }

            return;
        }
        if ($from !== OrderStatus::Cancelled || MonthlyRedemption::query()->where('order_id', $order->id)->exists()) {
            return;
        }
        $took = $running && MonthlyRedemption::query()->insertOrIgnore([
            'customer_id' => $order->customer_id, 'month' => $order->monthly_month, 'order_id' => $order->id, 'amount' => (int) $order->monthly_discount, 'created_at' => now(),
        ]) === 1;
        $this->note($order, $to, $took
            ? 'كود الخصم الشهري اتحسب على الطلب ده تاني'
            : 'كود الخصم الشهري '.($running ? 'اتستخدم في طلب تاني' : 'شهره خلص').'، والخصم فضل على الطلب ده زي ما هو', $by);
    }

    /**
     * What the account shows its owner, or null while the whole thing is off.
     *
     * @return array<string, mixed>|null
     */
    public function state(Customer $customer, ?Setting $setting = null): ?array
    {
        if (($s = MonthlyCode::on($setting)) === null) {
            return null;
        }
        $t = MonthlyCode::term($s);
        $use = MonthlyRedemption::query()->with('order:id,code')->where('customer_id', $customer->id)->where('month', $t['month'])->first();
        $history = self::uses()->where('customer_id', $customer->id)->orderByDesc('id')->get(['id', 'code', 'monthly_code', 'monthly_month', 'monthly_discount']);

        return [
            'month' => $t['month'], 'code' => $t['code'], 'amount' => $t['amount'], 'min' => $t['min'], 'open' => $t['open'],
            'last_day' => $t['last_day'], 'days_left' => $t['days_left'],
            'used' => $use !== null, 'order' => $use?->order?->code,
            'email' => $customer->email,
            // only offered in the box: nobody is written to on an address he did not save himself
            'suggested' => $customer->email === null ? Order::query()->where('customer_id', $customer->id)->whereNotNull('email')->latest('id')->value('email') : null,
            'reminder' => $customer->reminder_off_at === null,
            'history' => $history->map(fn (Order $o) => ['month' => $o->monthly_month, 'code' => $o->monthly_code, 'amount' => (int) $o->monthly_discount, 'order' => $o->code])->all(),
            'saved' => (int) $history->sum('monthly_discount'),
        ];
    }

    public function used(Customer $customer, string $month): bool
    {
        return MonthlyRedemption::query()->where('customer_id', $customer->id)->where('month', $month)->exists();
    }

    /** The orders that carry the discount and still stand: what the dashboard, the reports and the account add up. @return Builder<Order> */
    public static function uses(?string $month = null): Builder
    {
        return Order::query()->where('orders.monthly_discount', '>', 0)->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->when($month, fn (Builder $q) => $q->where('orders.monthly_month', $month));
    }

    private function note(Order $order, OrderStatus $status, string $note, ?User $by): void
    {
        OrderEvent::create(['order_id' => $order->id, 'status' => $status->value, 'at' => now(), 'note' => $note, 'user_id' => $by?->id]);
    }
}
