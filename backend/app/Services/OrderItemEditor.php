<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Support\Fmt;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Another piece in place of one, one more piece, or one less, on an order that has not left the shop.
 * Payments are never touched: the total changes under them, and what is left (or paid too much) follows.
 * Nothing is sent to the customer.
 */
class OrderItemEditor
{
    public const MAX_ITEMS = 20;

    public function __construct(private OrderRepricer $repricer, private SizeStock $stock) {}

    /** Why this order's pieces can't be added, replaced or removed, in the owner's words; null when they can. */
    public static function refusal(Order $order): ?string
    {
        if (! in_array($order->status, [OrderStatus::New, OrderStatus::DepositPaid, OrderStatus::InProgress, OrderStatus::Ready], true)) {
            return 'المنتجات بتتغيّر قبل الشحن بس، والطلب ده حالته «'.$order->status->label().'».';
        }
        // the code's discount was worked out by the sister shop's terms on these very pieces, and a used code can't be asked again
        if ($order->familyRedemption()->exists()) {
            return 'الطلب ده عليه كود من عائلة المتاجر، والخصم أو الهدية اتحسبوا على المنتجات دي ومايتحسبوش تاني. لو لازم تتغيّر، الغي الطلب وسجّل طلب جديد.';
        }

        return null;
    }

    /** What the owner was looking at: an order changed since (another tab, a form sent twice) is not changed again on top of it. */
    public static function stamp(Order $order): string
    {
        $order = Order::query()->withMoney()->findOrFail($order->id);

        return sha1(json_encode([
            $order->status->value, $order->shipping_fee, $order->discount, (int) $order->monthly_discount, (int) $order->paid,
            $order->items()->orderBy('id')->get()->map(fn (OrderItem $i) => [$i->id, $i->product_id, $i->fullName(), $i->unit_price, $i->qty, $i->colorsLine(), $i->card_text])->all(),
        ]));
    }

    /** The same, for the one piece «عدّل» writes on: a form opened before it was replaced would put the old price and colours on the new product. */
    public static function itemStamp(OrderItem $i): string
    {
        return sha1(json_encode([$i->id, $i->product_id, $i->fullName(), $i->unit_price, $i->unit_cost, $i->qty, $i->colorsLine()]));
    }

    /** @param array<string, mixed> $data as ItemRequest passes it */
    public function add(Order $order, array $data, User $by): Order
    {
        return $this->change($order, $data['seen'], $by, function (Order $order) use ($data) {
            if ($order->items()->count() >= self::MAX_ITEMS) {
                throw ValidationException::withMessages(['kind' => 'الطلب فيه '.Fmt::num(self::MAX_ITEMS).' بند، وده أكتر حاجة.']);
            }
            $item = $order->items()->create($this->row($data));
            $this->stock->take($item);

            return ['اتضاف '.self::line($item)];
        });
    }

    /** @param array<string, mixed> $data */
    public function replace(Order $order, int $itemId, array $data, User $by): Order
    {
        return $this->change($order, $data['seen'], $by, function (Order $order) use ($itemId, $data) {
            $item = $order->items()->lockForUpdate()->findOrFail($itemId);
            $row = $this->row($data);
            if ($row['kind'] === 'product' && $item->product_id === $row['product_id'] && $item->size_id === $row['size_id'] && ($item->size_id !== null || $item->size == $row['size'])) {
                throw ValidationException::withMessages(['product_id' => 'ده نفس المنتج'.($row['size'] ? ' بنفس المقاس' : '').' اللي في الطلب. لو عايز تغيّر سعره أو كميته أو ألوانه، استخدم «عدّل».']);
            }
            $before = clone $item;
            // the customer's photo stays on the piece: nobody can ask the history for it, and a photo no piece holds is deleted
            $this->stock->hold([$item->size_id, $row['size_id']]);
            $this->stock->giveBack($item);
            $item->update($row + ['photo_path' => $before->photo_path, 'stock_taken' => null]);
            $this->stock->take($item);

            return ['اتبدّل '.self::line($before).' بـ '.self::line($item), ...self::personal($before, $item)];
        });
    }

    public function remove(Order $order, int $itemId, string $seen, User $by): Order
    {
        return $this->change($order, $seen, $by, function (Order $order) use ($itemId) {
            $item = $order->items()->lockForUpdate()->findOrFail($itemId);
            if ($order->items()->count() <= 1) {
                throw ValidationException::withMessages(['item' => 'لازم يفضل منتج واحد على الأقل. لو الطلب كله اتلغى، غيّر حالته لـ «اتلغى».']);
            }
            $this->stock->giveBack($item);
            $item->delete();

            return ['اتشال '.self::line($item), ...self::personal($item)];
        });
    }

    /** @param Closure(Order): list<string> $do changes the pieces and says what changed */
    private function change(Order $order, string $seen, User $by, Closure $do): Order
    {
        return DB::transaction(function () use ($order, $seen, $by, $do) {
            Order::query()->lockForUpdate()->findOrFail($order->id);
            $order = Order::query()->withMoney()->findOrFail($order->id);
            if ($no = self::refusal($order)) {
                throw ValidationException::withMessages(['item' => $no]);
            }
            if (! hash_equals(self::stamp($order), $seen)) {
                throw ValidationException::withMessages(['item' => 'الطلب اتغيّر بعد ما فتحت الصفحة دي. حدّث الصفحة وشوف الأرقام الجديدة الأول.']);
            }
            $wasPending = $order->price_pending; // sync() writes the new one on $order
            $notes = $do($order);
            $this->repricer->sync($order, (int) $order->items_total); // refuses a discount the new total can't carry

            $now = Order::query()->withMoney()->findOrFail($order->id);
            $notes[0] .= '. الإجمالي '.($now->price_pending ? 'لسه هيتحدد' : 'بقى '.Fmt::money($now->total()))
                .($wasPending || $now->price_pending || $order->total() === $now->total() ? '' : ' بدل '.Fmt::money($order->total()));
            foreach ($notes as $note) {
                foreach (mb_str_split($note, 250) as $part) { // the column holds 255: a long one goes on in the next line, whole
                    OrderEvent::create(['order_id' => $now->id, 'status' => $now->status->value, 'at' => now(), 'note' => $part, 'user_id' => $by->id]);
                }
            }

            return $now;
        });
    }

    /** The same snapshot OrderPlacer takes: the name and the cost of today, and the price the owner saw. */
    private function row(array $data): array
    {
        $row = ['qty' => (int) $data['qty'], 'unit_price' => $data['unit_price'] ?? null, 'colors' => $data['colors'] ?? null, 'card_text' => $data['card_text'] ?? null];
        if ($data['kind'] === 'custom') {
            return $row + [
                'kind' => 'custom', 'product_id' => null, 'size_id' => null, 'size' => null, 'unit_cost' => null, 'name_snapshot' => 'هدية مخصوصة: '.$data['text'],
                'spec' => ['type' => '', 'colors' => [], 'occ' => '', 'card' => (string) $row['card_text'], 'text' => $data['text']],
            ];
        }
        $product = Product::query()->findOrFail($data['product_id']);
        $line = SizeLine::of($product, $data, true);

        return ['unit_price' => $row['unit_price'] ?? $line['unit_price'], 'colors' => $line['colors']] + $row + [
            'kind' => 'product', 'product_id' => $product->id, 'size_id' => $line['size_id'], 'size' => $line['size'],
            'unit_cost' => $line['unit_cost'], 'name_snapshot' => $product->name_ar, 'spec' => null,
        ];
    }

    private static function line(OrderItem $i): string
    {
        return '«'.$i->fullName().'» × '.Fmt::num($i->qty).' ('.($i->unit_price === null ? 'سعره لسه هيتحدد' : Fmt::money($i->unit_price).' للواحدة').')';
    }

    /** What the customer had asked for on the old piece and is not on the new one, word for word. @return list<string> */
    private static function personal(OrderItem $old, ?OrderItem $new = null): array
    {
        $lost = [];
        foreach (['الألوان' => fn (OrderItem $i) => $i->colorsLine(), 'المناسبة' => fn (OrderItem $i) => (string) ($i->spec['occ'] ?? ''), 'كلام الكارت' => fn (OrderItem $i) => (string) $i->card_text] as $label => $of) {
            $was = $of($old);
            if ($was !== '' && ($new === null || $of($new) !== $was)) {
                $lost[] = $label.': '.$was;
            }
        }
        if ($new === null && $old->photo_path) {
            $lost[] = 'كان معاه صورة من العميل';
        }

        if (($notes = $old->sizeNotes()) !== '' && $new?->sizeNotes() !== $notes) {
            $lost[] = 'ملاحظات المقاس: '.$notes;
        }

        return $lost === [] ? [] : ['اللي كان مكتوب على «'.$old->name_snapshot.'»: '.implode(' · ', $lost)];
    }
}
