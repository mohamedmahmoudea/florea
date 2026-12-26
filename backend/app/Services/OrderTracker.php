<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Order;
use App\Services\Family\FamilyOffers;
use App\Support\Phone;

class OrderTracker
{
    public function __construct(private FamilyOffers $family) {}

    /** Public order summary for code + phone. Never includes phone, address, full name, notes or unit prices. */
    public function find(string $code, string $phone): ?array
    {
        $normalized = Phone::normalize($phone);
        $code = strtoupper(trim($code));
        if ($normalized === null || $code === '') {
            return null;
        }

        $order = Order::withMoney()
            ->where('code', $code)->where('phone', $normalized)
            ->with(['items.product' => fn ($q) => $q->withTrashed(), 'items', 'events' => fn ($q) => $q->orderBy('at')->orderBy('id')])
            ->first();
        if ($order === null) {
            return null;
        }

        $parts = preg_split('/\s+/u', trim($order->customer_name)) ?: [];
        $last = null;

        // codes for the sister shops are shown here only: this answer needs the order's code and its mobile
        $codes = $this->family->codesOf($order);

        return $this->summary($order) + ($codes ? ['family' => $codes] : []) + [
            'first_name' => $parts[0] ?? '',
            // the time each status was reached: a later note under the same status (colours, deposit) isn't a new step for the customer
            'events' => $order->events->filter(function ($e) use (&$last) {
                $status = $e->status->forCustomer();
                $step = $status !== $last;
                $last = $status;

                return $step;
            })->map(fn ($e) => [
                'status' => $e->status->forCustomer()->value,
                'label' => $e->status->forCustomer()->label(),
                'at' => $e->at->timezone(config('app.timezone'))->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /**
     * The account's own orders, newest first, in the tracking page's words. Only orders linked to this account (placed signed in,
     * or claimed with their code): never every order that happens to carry the same mobile. `phone` is the number the order was
     * placed with, so the store can open track.html for it; the account holder placed or proved every one of these orders.
     */
    public function forCustomer(Customer $customer, int $limit = 30): array
    {
        return Order::withMoney()
            ->where('customer_id', $customer->id)
            ->with(['items.product' => fn ($q) => $q->withTrashed(), 'items'])
            ->orderByDesc('orders.id')->limit($limit)->get()
            ->map(fn (Order $o) => $this->summary($o) + [
                'phone' => $o->phone,
                'placed_at' => $o->created_at->timezone(config('app.timezone'))->toDateString(),
            ])->values()->all();
    }

    private function summary(Order $order): array
    {
        return [
            'code' => $order->code,
            'status' => $order->status->forCustomer()->value,
            'status_label' => $order->status->forCustomer()->label(),
            'due_date' => $order->due_date->toDateString(),
            'price_pending' => (bool) $order->price_pending,
            'balance' => $order->price_pending ? null : $order->balance(),
            // why the balance is less than the pieces add up to
            ...($order->monthly_discount > 0 ? ['monthly' => ['month' => $order->monthly_month, 'code' => $order->monthly_code, 'amount' => (int) $order->monthly_discount]] : []),
            'items' => $order->items->map(fn ($i) => [
                'name' => $i->product?->name_ar ?? $i->name_snapshot,
                'name_en' => $i->product?->name_en ?? $i->name_snapshot,
                'qty' => (int) $i->qty,
                ...(($size = $i->sizeForStore()) ? ['size' => $size] : []),
            ])->values()->all(),
        ];
    }
}
