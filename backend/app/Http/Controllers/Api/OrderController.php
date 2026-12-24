<?php

namespace App\Http\Controllers\Api;

use App\Enums\OrderSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PlaceOrderRequest;
use App\Models\Order;
use App\Services\CustomerTokens;
use App\Services\Family\FamilyOffers;
use App\Services\OrderPlacer;
use App\Support\Unfinished;
use Illuminate\Http\JsonResponse;

class OrderController extends Controller
{
    public function store(PlaceOrderRequest $request, OrderPlacer $placer, CustomerTokens $tokens, FamilyOffers $family): JsonResponse
    {
        $data = $request->validated();
        $hasCustom = collect($data['items'])->contains(fn ($i) => $i['kind'] === 'custom');
        // signed in: the order joins the account's «طلباتي». A stale or unknown token never stops an order: it is placed as a guest's.
        $customer = $tokens->fromRequest($request);

        $order = $placer->place($data, $hasCustom ? OrderSource::SiteCustom : OrderSource::Site, null, $customer);
        $created = $order->wasRecentlyCreated;
        if ($created) {
            rescue(fn () => $family->issue($order->id, 'placed'));
            Unfinished::forget($request); // whatever number this browser had typed first
        }
        $order = Order::withMoney()->findOrFail($order->id);

        return response()->json([
            'code' => $order->code,
            'items_total' => (int) $order->items_total,
            'deposit_due' => (int) $order->deposit_due,
            'price_pending' => (bool) $order->price_pending,
            'due_date' => $order->due_date->toDateString(),
            'rush' => (bool) $order->rush,
        ] + $family->orderSummary($order)
            + ($order->monthly_discount > 0 ? ['monthly_discount' => (int) $order->monthly_discount, 'total' => $order->total()] : []), $created ? 201 : 200);
    }
}
