<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Family\FamilyFeed;
use App\Services\Family\FamilyOffers;
use App\Services\Family\FamilyView;
use App\Services\SizeLine;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FamilyController extends Controller
{
    private const JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    /** GET /api/family: what the static store shows of its sister shops, already filtered. */
    public function show(FamilyView $view): JsonResponse
    {
        return response()->json($view->forStore(), 200, [], self::JSON)->header('Cache-Control', 'public, max-age=60');
    }

    /** POST /api/family/quote: what a code takes off this bag. Prices come from here, never from the page; nothing is used up. */
    public function quote(Request $request, FamilyOffers $offers): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.product_id' => ['required', 'string', 'max:80'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:20'],
            ...SizeLine::rules(),
        ]);
        $total = SizeLine::total($data['items']);
        $b = $offers->quote($data['token'], $total) ?? throw FamilyOffers::refused();

        return response()->json([
            'items_total' => $total, 'discount' => $b['amount'], 'total' => $total - $b['amount'],
            'deposit_due' => Money::deposit($total - $b['amount'], (int) Setting::current()->deposit_percent),
            'title' => $b['title'], 'gift' => $b['gift'],
        ], 200, [], self::JSON);
    }

    /** GET /family/v1/products.json: this store's products for its sister shops. Public: only what the store already shows. */
    public function feed(Request $request, FamilyFeed $feed): JsonResponse
    {
        $q = $request->query('q');
        $ids = $request->query('ids');
        $category = $request->query('category');

        return response()->json($feed->toArray(
            is_string($q) ? mb_substr(trim($q), 0, 100) : '',
            is_string($ids) && trim($ids) !== '' ? array_slice(array_filter(array_map('trim', explode(',', $ids))), 0, 50) : null,
            (int) (is_numeric($request->query('limit')) ? $request->query('limit') : 50),
            is_string($category) && trim($category) !== '' ? mb_substr(trim($category), 0, 120) : null,
        ), 200, [], self::JSON)->header('Cache-Control', 'public, max-age=300');
    }
}
