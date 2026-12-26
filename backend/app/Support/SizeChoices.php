<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ProductSize;

/** The sizes of a product as the dashboard's order forms offer them (public/admin/order-sizes.js). Null for a product with nothing to choose. */
final class SizeChoices
{
    /** @return array{sizes: list<array<string, mixed>>, special: ?array<string, mixed>}|null */
    public static function of(Product $p): ?array
    {
        $special = CustomSize::forStore($p->custom_size);
        if (! $p->sized() && $special === null) {
            return null;
        }
        $today = Today::date();

        return [
            'sizes' => $p->sized() ? $p->sizes->map(function (ProductSize $z) use ($today) {
                $dims = Dimensions::text($z->dims());
                $left = $z->stock === null ? '' : ($z->stock > 0 ? '، الجاهز '.$z->stock : '، خلص');

                return [
                    'id' => $z->id, 'name' => $z->name_ar.($dims !== '' ? ' ('.$dims.')' : ''),
                    'note' => $left.($z->available ? '' : '، موقوف في المتجر'),
                    // the owner may sell a stopped size, not one that ran out (SizeLine)
                    'ok' => $z->stock !== 0, 'price' => $z->salePrice(), 'was' => $z->struckPrice(),
                    'lead' => $z->leadDays(), 'ready' => $today->addDays($z->leadDays())->toDateString(),
                ];
            })->values()->all() : [],
            'special' => $special === null ? null : $special + ['days' => $days = (int) ($special['lead'] ?? $p->lead_days), 'ready' => $today->addDays($days)->toDateString()],
        ];
    }
}
