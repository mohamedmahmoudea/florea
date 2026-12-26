<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductSize;
use App\Support\CustomSize;
use App\Support\Fmt;
use Illuminate\Validation\ValidationException;

/**
 * What one piece of a product is sold at: the product itself, one of its sizes, or a special size the customer typed. The one place
 * an order line is priced from, for the store, the dashboard and the codes' quotes, so none of them can disagree.
 */
class SizeLine
{
    /**
     * The snapshot an order line keeps. A size that can't be ordered stops the order, by the product's name.
     *
     * @param  array<string, mixed>  $item  size_id, or custom_size {length, width, color, notes}
     * @param  bool  $byAdmin  the owner may sell a size that is stopped in the store, never one that has run out
     * @return array{size_id: ?int, size: ?array<string, mixed>, unit_price: ?int, unit_cost: ?int, lead: int, colors: ?string}
     */
    public static function of(Product $p, array $item, bool $byAdmin = false, string $key = 'size_id'): array
    {
        $no = fn (string $why) => throw ValidationException::withMessages([$key => $why]);
        $colors = $item['colors'] ?? null;

        if (is_array($special = $item['custom_size'] ?? null)) {
            $terms = CustomSize::on($p->custom_size) ?? $no('«'.$p->name_ar.'» مابيتعملش بمقاس خاص دلوقتي. اختار من المقاسات المتاحة.');
            [$length, $width] = [round((float) $special['length'], 2), round((float) $special['width'], 2)];
            if ($why = CustomSize::refusal($terms, $length, $width)) {
                $no('المقاس الخاص في «'.$p->name_ar.'»: '.$why.'.');
            }
            $color = trim((string) ($special['color'] ?? ''));
            $lead = (int) ($terms['lead'] ?? $p->lead_days);

            return [
                'size_id' => null, 'size' => CustomSize::snapshot($length, $width, trim((string) ($special['notes'] ?? '')), $lead),
                'unit_price' => CustomSize::price($terms, $length, $width),
                'unit_cost' => null, // nobody knows it yet: the owner writes it on the line
                'lead' => $lead, 'colors' => implode('، ', array_unique(array_filter([trim((string) $colors), $color]))) ?: null,
            ];
        }

        $id = $item['size_id'] ?? null;
        if (! $p->sized()) {
            if ($id !== null) {
                $no('المقاس اللي اخترته من «'.$p->name_ar.'» مابقاش موجود. راجع المنتج واطلبه تاني.');
            }

            return ['size_id' => null, 'size' => null, 'unit_price' => $p->salePrice(), 'unit_cost' => $p->cost, 'lead' => (int) $p->lead_days, 'colors' => $colors];
        }

        if ($id === null) {
            $no('اختار المقاس من «'.$p->name_ar.'».');
        }
        /** @var ?ProductSize $size */
        $size = $p->sizes->firstWhere('id', (int) $id) ?? $no('المقاس اللي اخترته من «'.$p->name_ar.'» مابقاش موجود. اختار مقاس تاني.');
        if (! $size->ok() && ! ($byAdmin && $size->stock !== 0)) {
            $no('مقاس «'.$size->name_ar.'» من «'.$p->name_ar.'» مش متوفر دلوقتي. اختار مقاس تاني.');
        }

        return ['size_id' => $size->id, 'size' => $size->snapshot(), 'unit_price' => $size->salePrice(), 'unit_cost' => $size->unitCost(), 'lead' => $size->leadDays(), 'colors' => $colors];
    }

    /**
     * What a bag's pieces add up to for a code's quote: nothing is refused here, a line that can't be priced counts nothing, and the
     * order itself is checked when it is placed.
     *
     * @param  list<array<string, mixed>>  $items  product_id, qty, and size_id or custom_size
     */
    public static function total(array $items): int
    {
        $products = Product::query()->with('sizes')->whereIn('id', array_column($items, 'product_id'))->get()->keyBy('id');

        return (int) collect($items)->sum(function (array $i) use ($products) {
            if (! $p = $products->get($i['product_id'])) {
                return 0;
            }
            try {
                return (int) self::of($p, $i)['unit_price'] * (int) $i['qty'];
            } catch (ValidationException) {
                return 0;
            }
        });
    }

    /**
     * The dashboard's own form sends the size's list and the special size's fields together, whichever is in use: only the chosen one is kept.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public static function typed(array $item): array
    {
        $special = ($item['size_id'] ?? null) === 'special';
        if (! $special && ($item['size_id'] ?? null) !== null) {
            $item['custom_size'] = null;
        }
        if ($special) {
            $item['size_id'] = null;
            $item['custom_size'] = (array) ($item['custom_size'] ?? []);
            foreach (['length', 'width'] as $side) {
                $item['custom_size'][$side] = Fmt::latin($item['custom_size'][$side] ?? null);
            }
        }
        if (($item['kind'] ?? null) === 'custom') {
            $item['size_id'] = $item['custom_size'] = null;
        }

        return $item;
    }

    /** The two keys an item may carry, for the requests that take one. @return array<string, mixed> */
    public static function rules(string $at = 'items.*.'): array
    {
        return [
            $at.'size_id' => ['nullable', 'integer', 'min:1'],
            $at.'custom_size' => ['nullable', 'array'],
            $at.'custom_size.length' => ['required_with:'.$at.'custom_size', 'numeric', 'decimal:0,2', 'gt:0', 'max:'.CustomSize::MAX_SIDE],
            $at.'custom_size.width' => ['required_with:'.$at.'custom_size', 'numeric', 'decimal:0,2', 'gt:0', 'max:'.CustomSize::MAX_SIDE],
            $at.'custom_size.color' => ['nullable', 'string', 'max:120'],
            $at.'custom_size.notes' => ['nullable', 'string', 'max:300'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(string $at = 'items.*.'): array
    {
        return [
            $at.'size_id.*' => 'اختار المقاس من القايمة.',
            $at.'custom_size.length.*' => 'اكتب الطول بالسنتيمتر، رقم من 1 لـ '.CustomSize::MAX_SIDE.'.',
            $at.'custom_size.width.*' => 'اكتب العرض بالسنتيمتر، رقم من 1 لـ '.CustomSize::MAX_SIDE.'.',
            $at.'custom_size.color.*' => 'اللون لحد 120 حرف.',
            $at.'custom_size.notes.*' => 'الملاحظات لحد 300 حرف.',
        ];
    }
}
