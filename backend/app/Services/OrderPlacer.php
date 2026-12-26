<?php

namespace App\Services;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\Family\FamilyOffers;
use App\Services\Monthly\MonthlyOffer;
use App\Support\DueDate;
use App\Support\Email;
use App\Support\MapLink;
use App\Support\Money;
use App\Support\Phone;
use App\Support\Today;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class OrderPlacer
{
    public function __construct(private FamilyOffers $family, private OrderMailer $mailer, private MonthlyOffer $monthly, private SizeStock $stock) {}

    public const PHOTO_PATTERN = '#^pending/[A-Za-z0-9]{40}\.(jpg|jpeg|png|webp)$#';

    /**
     * One data shape for the public API and the admin form (admin passes $by and may add
     * customer.address, shipping_fee, discount and item unit_price). A product line may carry size_id or custom_size (SizeLine).
     *
     * @param array{client_ref?:?string, customer:array, items:array, shipping_fee?:int, discount?:int, family?:array{token:string, items_total:int, discount:int}, monthly?:array{code:string, items_total:int, discount:int}} $data
     */
    public function place(array $data, OrderSource $source, ?User $by = null, ?Customer $customer = null): Order
    {
        $ref = $data['client_ref'] ?? null;
        if ($ref !== null && ($existing = Order::where('client_ref', $ref)->first())) {
            return $existing;
        }

        try {
            $order = DB::transaction(fn () => $this->create($data, $source, $by, $customer));
            $this->mailer->placed($order);

            return $order;
        } catch (UniqueConstraintViolationException $e) {
            // A concurrent retry with the same client_ref won the race: hand back its order.
            if ($ref !== null && ($existing = Order::where('client_ref', $ref)->first())) {
                return $existing;
            }
            // the code's unique pair: another order used it a moment ago. Nothing was saved
            if (isset($data['family'])) {
                throw FamilyOffers::refused();
            }
            // the same for the month's code: once an account and month, and the other order took it
            if (isset($data['monthly'])) {
                throw MonthlyOffer::refused();
            }
            throw $e;
        }
    }

    private function create(array $data, OrderSource $source, ?User $by, ?Customer $account): Order
    {
        $settings = Setting::current();
        $customer = $data['customer'];
        $isAdmin = $by !== null;

        $rows = [];
        $itemsTotal = 0;
        $maxLead = 0;
        $pending = false;
        $photoMissing = false;

        foreach ($data['items'] as $n => $item) {
            $qty = (int) $item['qty'];
            $photo = $this->acceptPhoto($item['photo'] ?? null, $photoMissing);
            if (($item['kind'] ?? 'product') === 'custom') {
                $spec = $this->cleanSpec($item['spec'] ?? []);
                $price = $isAdmin && isset($item['unit_price']) ? (int) $item['unit_price'] : null;
                $maxLead = max($maxLead, (int) config('florea.custom_lead_days'));
                $rows[] = [
                    'kind' => 'custom', 'product_id' => null,
                    'name_snapshot' => 'هدية مخصوصة: '.($spec['text'] !== '' ? $spec['text'] : $this->categoryName($spec['type'] ?? '')),
                    'unit_price' => $price, 'unit_cost' => null, 'qty' => $qty,
                    'colors' => null, 'card_text' => $spec['card'] ?? null,
                    'photo_path' => $photo, 'spec' => $spec,
                ];
            } else {
                $product = Product::findOrFail($item['product_id']);
                $line = SizeLine::of($product, $item, $isAdmin, "items.{$n}.size_id");
                $price = $isAdmin && isset($item['unit_price']) ? (int) $item['unit_price'] : $line['unit_price'];
                $maxLead = max($maxLead, $line['lead']);
                $rows[] = [
                    'kind' => 'product', 'product_id' => $product->id,
                    'name_snapshot' => $product->name_ar,
                    'unit_price' => $price, 'unit_cost' => $line['unit_cost'], 'qty' => $qty,
                    'colors' => $line['colors'], 'card_text' => $item['card_text'] ?? null,
                    'photo_path' => $photo, 'spec' => null,
                    // named only when there is one, so an order still goes in while the new columns are on their way
                    ...($line['size'] ? ['size_id' => $line['size_id'], 'size' => $line['size']] : []),
                ];
            }
            $last = $rows[array_key_last($rows)];
            if ($last['unit_price'] === null) {
                $pending = true;
            } else {
                $itemsTotal += $last['unit_price'] * $qty;
            }
        }

        $shipping = $isAdmin ? max(0, (int) ($data['shipping_fee'] ?? 0)) : 0;
        $discount = $isAdmin ? max(0, (int) ($data['discount'] ?? 0)) : 0;
        if (! $pending && $discount > $itemsTotal + $shipping) {
            throw ValidationException::withMessages(['discount' => 'الخصم أكبر من إجمالي الطلب.']);
        }

        if (! $isAdmin && isset($data['monthly'], $data['family'])) {
            throw MonthlyOffer::refused(MonthlyOffer::ONE_CODE);
        }
        // checked again here, inside the transaction that saves the order: what was shown in the bag may be gone by now
        $benefit = ! $isAdmin && isset($data['family']) ? $this->family->confirm($data['family'], $itemsTotal) : null;
        $familyDiscount = $benefit['amount'] ?? 0;
        $month = ! $isAdmin && isset($data['monthly']) ? $this->monthly->confirm($data['monthly'], $itemsTotal, $account, $settings) : null;

        $wanted = ! empty($customer['wanted_date']) ? CarbonImmutable::parse($customer['wanted_date']) : null;
        $due = DueDate::compute($wanted, $maxLead, Today::date());

        $order = Order::create([
            'client_ref' => $data['client_ref'] ?? null,
            'source' => $source,
            'customer_id' => $account?->id,
            'status' => OrderStatus::New,
            'customer_name' => trim($customer['name']),
            'phone' => Phone::normalize($customer['phone']) ?? $customer['phone'],
            'email' => Email::clean($customer['email'] ?? null),
            'governorate' => $customer['governorate'],
            'address' => $isAdmin ? ($customer['address'] ?? null) : null,
            'map_url' => is_string($customer['map_url'] ?? null) ? MapLink::normalize($customer['map_url']) : null,
            'wanted_date' => $wanted?->toDateString(),
            'due_date' => $due['due']->toDateString(),
            'rush' => $due['rush'],
            'shipping_fee' => $shipping,
            'discount' => $discount,
            'family_discount' => $familyDiscount,
            // named only when there is one, so an order still goes in while the new columns are on their way (docs/MONTHLY-CODE.md)
            ...($month ? ['monthly_discount' => $month['amount'], 'monthly_code' => $month['code'], 'monthly_month' => $month['month']] : []),
            'deposit_due' => Money::deposit($itemsTotal - $familyDiscount - ($month['amount'] ?? 0), (int) $settings->deposit_percent),
            'price_pending' => $pending,
            'notes' => $customer['notes'] ?? null,
        ]);
        $order->update(['code' => 'FL-'.str_pad((string) $order->id, 4, '0', STR_PAD_LEFT)]);

        $this->stock->takeAll(array_map(fn (array $row) => $order->items()->create($row), $rows)); // refuses what has just run out

        if ($benefit !== null) {
            $this->family->redeem($benefit, $order);
        }
        if ($month !== null) {
            $this->monthly->redeem($month, $order);
        }

        $this->event($order, $isAdmin ? 'اتسجّل من اللوحة' : 'طلب من الموقع', $by);
        if ($photoMissing) {
            $this->event($order, 'صورة البرواز ماوصلتش، اطلبها على واتساب', $by);
        }

        return $order;
    }

    private function event(Order $order, string $note, ?User $by): void
    {
        OrderEvent::create([
            'order_id' => $order->id, 'status' => OrderStatus::New->value,
            'at' => now(), 'note' => $note, 'user_id' => $by?->id,
        ]);
    }

    private function acceptPhoto(mixed $token, bool &$missing): ?string
    {
        if ($token === null || $token === '') {
            return null;
        }
        if (is_string($token) && preg_match(self::PHOTO_PATTERN, $token)
            && Storage::disk('local')->exists('order-photos/'.$token)) {
            return $token;
        }
        $missing = true;

        return null;
    }

    private function cleanSpec(mixed $spec): array
    {
        $spec = is_array($spec) ? $spec : [];
        $colors = array_values(array_filter(
            array_map(fn ($c) => is_string($c) ? trim($c) : '', (array) ($spec['colors'] ?? []))
        ));

        return [
            'type' => (string) ($spec['type'] ?? ''),
            'colors' => $colors,
            'occ' => (string) ($spec['occ'] ?? ''),
            'card' => (string) ($spec['card'] ?? ''),
            // Free-text description typed by an admin for a manual custom item.
            'text' => mb_substr(trim((string) ($spec['text'] ?? '')), 0, 200),
        ];
    }

    private function categoryName(string $type): string
    {
        return Category::find($type)?->name_ar ?? $type;
    }
}
