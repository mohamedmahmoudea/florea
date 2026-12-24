<?php

namespace App\Services\Family;

use App\Enums\OrderStatus;
use App\Models\FamilyCode;
use App\Models\FamilyRedemption;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Offers between the shops. An order here may earn a code for a sister shop (issue), and a sister shop's code takes its benefit
 * here (quote, confirm, redeem). Everything is worked out from this store's own copy of the settings: no call to another shop.
 */
class FamilyOffers
{
    /** The same words for every reason: the customer can do nothing with the difference, and a guesser learns nothing. */
    public const REFUSED = 'الكود غير صالح أو العرض غير متاح حاليًا';

    public const CHANGED = 'السعر اتغيّر وإنت بتطلب. راجع الإجمالي الجديد وأكّد الطلب تاني.';

    public function __construct(private FamilySnapshot $snapshot) {}

    public static function refused(): ValidationException
    {
        return ValidationException::withMessages(['family_code' => self::REFUSED]);
    }

    /**
     * What a code takes off this much of products, or null when it is not good here and now. Uses nothing up.
     *
     * @return array{iss:string, jti:string, offer_id:int, rev:int, amount:int, gift:?array, title:array}|null
     */
    public function quote(string $token, int $itemsTotal): ?array
    {
        $p = FamilyToken::read(trim($token));
        $s = $p ? $this->snapshot->current() : null;
        $me = FamilyShops::me();
        $now = CarbonImmutable::now()->getTimestamp();
        if ($s === null || $p['aud'] !== $me || $p['iss'] === $me || $p['iat'] > $now + 300 || $now > $p['exp'] || ! $s['offers']['enabled']) {
            return null;
        }
        $offer = collect($s['offers']['items'])->firstWhere('id', $p['offer']);
        if (! $offer || ! $offer['enabled'] || $offer['redeem_shop'] !== $me || ! in_array($p['iss'], $offer['issuer_shops'], true) || ! FamilyView::within($offer)) {
            return null;
        }
        // the customer gets what the code promised when it was given, even if the offer has changed since
        $terms = $offer['revision'] === $p['rev'] ? $offer : collect($offer['past_revisions'])->firstWhere('revision', $p['rev']);
        if (! $terms || $itemsTotal <= 0 || $itemsTotal < $terms['redeem_min_spend']) {
            return null;
        }
        if (FamilyRedemption::query()->where('iss', $p['iss'])->where('jti', $p['jti'])->exists()) {
            return null;
        }

        return ['iss' => $p['iss'], 'jti' => $p['jti'], 'offer_id' => $p['offer'], 'rev' => $p['rev'],
            'amount' => self::amount($terms['benefit'], $itemsTotal), 'gift' => $terms['benefit']['gift_label'], 'title' => $offer['title']];
    }

    /** Whole pounds, never more than the products. */
    public static function amount(array $benefit, int $itemsTotal): int
    {
        $off = match ($benefit['type']) {
            'fixed' => (int) round($benefit['value']),
            'percent' => min((int) round($itemsTotal * $benefit['value'] / 100), (int) ($benefit['max_discount'] ?? PHP_INT_MAX)),
            default => 0,
        };

        return max(0, min($off, $itemsTotal));
    }

    /**
     * The code at the moment of the order. A code that is no longer good, or numbers that are not the ones the customer saw,
     * stop the order: nothing is saved at another total.
     *
     * @param  array{token:string, items_total:int, discount:int}  $sent
     */
    public function confirm(array $sent, int $itemsTotal): array
    {
        $benefit = $this->quote($sent['token'], $itemsTotal) ?? throw self::refused();
        if ((int) $sent['items_total'] !== $itemsTotal || (int) $sent['discount'] !== $benefit['amount']) {
            throw ValidationException::withMessages(['family_total' => self::CHANGED]);
        }

        return $benefit;
    }

    /** Uses the code up, in the order's own transaction. Two orders with one code: the unique index lets one through (OrderPlacer::place answers the other). */
    public function redeem(array $benefit, Order $order): void
    {
        FamilyRedemption::create([
            'iss' => $benefit['iss'], 'jti' => $benefit['jti'], 'order_id' => $order->id, 'offer_id' => $benefit['offer_id'], 'rev' => $benefit['rev'],
            'amount' => $benefit['amount'], 'gift_label' => $benefit['gift']['ar'] ?? null, 'title' => mb_substr($benefit['title']['ar'], 0, 255),
        ]);
    }

    /** Gives an order the codes it has earned. Asking again gives nothing new: one code for each order and offer. */
    public function issue(int $orderId, string $event): void
    {
        $s = FamilyToken::ready() ? $this->snapshot->current() : null;
        if ($s === null || ! $s['offers']['enabled']) {
            return;
        }
        $order = Order::withMoney()->findOrFail($orderId);
        // Floréa takes a deposit, so its "delivered" is the confirmed deposit, or any step after it
        $confirmed = ! in_array($order->status, [OrderStatus::New, OrderStatus::Cancelled], true);
        if ($order->status === OrderStatus::Cancelled || ($event === 'delivered' && ! $confirmed)) {
            return;
        }
        $spent = (int) $order->items_total - (int) $order->discount - $order->offCode();
        $me = FamilyShops::me();
        $now = CarbonImmutable::now();
        foreach ($s['offers']['items'] as $o) {
            if (! $o['enabled'] || $o['issue_on'] !== $event || $o['redeem_shop'] === $me || ! in_array($me, $o['issuer_shops'], true)
                || ! FamilyView::within($o) || $spent < $o['source_min_spend']) {
                continue;
            }
            $exp = $now->getTimestamp() + $o['token_ttl_days'] * 86400;
            if ($o['ends_at'] !== null) {
                $exp = min($exp, CarbonImmutable::parse($o['ends_at'])->getTimestamp());
            }
            $jti = FamilyToken::jti();
            $token = FamilyToken::sign(['v' => 1, 'iss' => $me, 'aud' => $o['redeem_shop'], 'offer' => $o['id'], 'rev' => $o['revision'], 'jti' => $jti, 'iat' => $now->getTimestamp(), 'exp' => $exp]);
            if (FamilyCode::query()->where('order_id', $order->id)->where('offer_id', $o['id'])->exists()) {
                continue;
            }
            try {
                FamilyCode::create(['order_id' => $order->id, 'offer_id' => $o['id'], 'rev' => $o['revision'], 'jti' => $jti, 'token' => $token, 'expires_at' => CarbonImmutable::createFromTimestamp($exp, config('app.timezone'))]);
            } catch (UniqueConstraintViolationException) {
                // the same step recorded twice at the same moment: the first code stands
            }
        }
    }

    /** The codes of one order that still work, for the customer's own order page. @return list<array<string, mixed>> */
    public function codesOf(Order $order): array
    {
        $codes = FamilyCode::query()->where('order_id', $order->id)->where('expires_at', '>=', CarbonImmutable::now())->orderBy('id')->get();
        $s = $codes->isEmpty() || $order->status === OrderStatus::Cancelled ? null : $this->snapshot->current();
        if ($s === null || ! $s['offers']['enabled']) {
            return [];
        }
        $out = [];
        foreach ($codes as $code) {
            $o = collect($s['offers']['items'])->firstWhere('id', $code->offer_id);
            if (! $o || ! $o['enabled'] || ! FamilyView::within($o)) {
                continue; // it would be refused there too
            }
            $shop = collect($s['shops'])->firstWhere('id', $o['redeem_shop']);
            $out[] = ['token' => $code->token, 'title' => $o['title'], 'terms' => $o['terms'], 'shop' => $o['redeem_shop'],
                'shop_name' => $shop['name'] ?? ['ar' => FamilyShops::name($o['redeem_shop']), 'en' => FamilyShops::name($o['redeem_shop'])],
                'url' => FamilyShops::url($o['redeem_shop']).'/#family='.$code->token, 'expires_at' => $code->expires_at->toIso8601String()];
        }

        return $out;
    }

    /** What a new order's answer says about the family. Empty for an order that has nothing to do with it. */
    public function orderSummary(Order $order): array
    {
        $out = [];
        if ($r = $order->familyRedemption) {
            $out['family_discount'] = (int) $order->family_discount;
            $out['total'] = $order->total();
            $out['family_gift'] = $r->gift_label;
        }
        if ($codes = $this->codesOf($order)) {
            $out['family'] = $codes;
        }

        return $out;
    }
}
