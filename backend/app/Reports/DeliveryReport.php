<?php

namespace App\Reports;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Reports\Kit\Column;
use App\Reports\Kit\Report;
use App\Reports\Kit\Section;
use Illuminate\Database\Eloquent\Builder;

/** «كشف الشحن والتحصيل»: the parcels to hand over, the ones on the road, and the ones that arrived with money still to come. Always as it is now. */
final class DeliveryReport
{
    /** In the order they are printed. */
    private const STATUSES = [OrderStatus::Ready, OrderStatus::Shipped, OrderStatus::Delivered];

    /** @return Builder<Order> with its money. A delivered order is on the sheet only until all of it is paid. */
    public static function query(): Builder
    {
        $items = OrderItem::query()->selectRaw('COALESCE(SUM(unit_price * qty), 0)')->whereColumn('order_items.order_id', 'orders.id')->toBase();
        $paid = Payment::query()->selectRaw("COALESCE(SUM(CASE WHEN kind = 'refund' THEN -amount ELSE amount END), 0)")->whereColumn('payments.order_id', 'orders.id')->toBase();

        return Order::query()->withMoney()->whereIn('orders.status', self::STATUSES)->where(fn (Builder $q) => $q
            ->where('orders.status', '!=', OrderStatus::Delivered->value)
            ->orWhere('orders.price_pending', true)
            ->orWhereRaw('('.$items->toSql().') + orders.shipping_fee - orders.discount - orders.family_discount - orders.monthly_discount > ('.$paid->toSql().')'));
    }

    /** What the courier brings back; null while the price is not known. */
    private static function due(Order $o): ?int
    {
        return $o->price_pending ? null : max(0, $o->balance());
    }

    public static function make(): Report
    {
        $orders = self::query()->with('items')->orderByDesc('orders.rush')->orderBy('orders.due_date')->orderBy('orders.id')->get()
            ->sortBy(fn (Order $o) => array_search($o->status, self::STATUSES, true))->values(); // a stable sort: the days stay in order inside each status
        $figure = function (OrderStatus $status, string $label) use ($orders) {
            $of = $orders->where('status', $status);

            return ['label' => $label, 'value' => (int) $of->sum(self::due(...)), 'type' => Column::MONEY, 'hint' => 'عدد الطلبات '.$of->count()];
        };
        $pending = $orders->where('price_pending', true)->count();

        return new Report('delivery', 'كشف الشحن والتحصيل', Period::current(), [
            $figure(OrderStatus::Ready, 'هيتشحن'),
            $figure(OrderStatus::Shipped, 'في الطريق'),
            $figure(OrderStatus::Delivered, 'اتسلم ولسه متحصّلش'),
        ], [
            new Section('الطلبات', [
                new Column('code', 'الطلب', Column::CODE, 10),
                new Column('status', 'الحالة', width: 10),
                new Column('due_date', 'التسليم يوم', Column::DATE, 12),
                new Column('name', 'العميل', width: 17),
                new Column('phone', 'الموبايل', Column::CODE, 13),
                new Column('governorate', 'المحافظة', width: 11),
                new Column('address', 'العنوان', width: 32),
                new Column('pieces', 'القطع', Column::INT, 7, total: true),
                new Column('due', 'المطلوب تحصيله', Column::MONEY, 13, total: true),
                new Column('rush', 'مستعجل', width: 10, pdf: false),
                new Column('map', 'المكان على الخريطة', width: 30, pdf: false),
                new Column('notes', 'ملاحظات', width: 24, pdf: false),
            ], $orders->map(fn (Order $o) => [
                'code' => $o->code,
                'status' => $o->status->label(),
                'due_date' => $o->due_date,
                'name' => $o->customer_name,
                'phone' => $o->phone,
                'governorate' => $o->governorate,
                'address' => $o->address,
                'pieces' => (int) $o->items->sum('qty'),
                'due' => self::due($o),
                'rush' => $o->rush ? 'مستعجل' : null,
                'map' => $o->map_url,
                'notes' => $o->notes,
            ])->all()),
        ], [], null, array_values(array_filter([
            'المطلوب تحصيله = إجمالي الطلب بالشحن ناقص كل اللي اتدفع. الطلب اللي اتسلّم بيخرج من الكشف أول ما يبقى «تم التحصيل» أو تسجّل باقي فلوسه.',
            $pending ? 'السعر لسه ماتحددش في '.Words::orders($pending).'، فخانة التحصيل فاضية فيه.' : null,
        ])));
    }
}
