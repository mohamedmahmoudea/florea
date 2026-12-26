<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductSize;
use App\Support\CustomSize;
use App\Support\Dimensions;
use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Validation\Validator;

/**
 * The sizes part of the product's form (resources/views/admin/products/sizes.blade.php): «المقاسات والأسعار», «المقاسات والأبعاد»,
 * the handmade notice and the special size. A post without it (`sizes_form`) leaves all of them alone.
 */
class SizesForm
{
    public const VIEWS = ['from' => 'يبدأ من', 'range' => 'من – إلى'];

    /** The four sides, each from and to. */
    private const MEASURES = ['length_from', 'length_to', 'width_from', 'width_to', 'height_from', 'height_to', 'diameter_from', 'diameter_to'];

    /** What a phone types: Arabic digits, an Arabic decimal point, and text that is only spaces. */
    public static function clean(Request $request): void
    {
        if (! $request->has('sizes_form')) {
            return;
        }
        $clean = function (mixed $v) use (&$clean) {
            if (is_array($v)) {
                return array_map($clean, $v);
            }
            $n = is_string($v) ? strtr(Fmt::latin(trim($v)), ['٫' => '.', ',' => '.']) : $v;

            return is_string($n) && preg_match('/^\d*\.?\d+$/', $n) ? $n : $v; // only a number is rewritten: a name keeps its own digits
        };
        foreach (['dims', 'custom'] as $key) {
            $request->merge([$key => $clean((array) $request->input($key, []))]);
        }
        $names = ['name_ar', 'name_en', 'note_ar', 'note_en', 'sku', 'images'];
        $request->merge(['sizes' => array_map(fn ($z) => is_array($z)
            ? array_intersect_key($z, array_flip($names)) + (($z['discount'] ?? null) === 'own' ? [] : ['discount_percent' => null]) + $clean($z)
            : [], (array) $request->input('sizes', []))]);

        // switched on, a blank row appeared, switched off again: nobody would find what is wrong in a row that is folded away
        if (! $request->boolean('sizes_on')) {
            $request->merge(['sizes' => array_filter($request->input('sizes'), fn ($z) => array_filter([$z['id'] ?? null, $z['name_ar'] ?? null, $z['price'] ?? null]) !== [])]);
        }

        // sold in sizes only: the product's own price is not asked for, and starts as the cheapest
        $prices = array_filter(array_column($request->input('sizes'), 'price'), fn ($p) => is_numeric($p) && $p > 0);
        if ($request->boolean('sizes_on') && $prices !== [] && trim((string) $request->input('price')) === '') {
            $request->merge(['price' => (string) min($prices)]);
        }
    }

    /** @return array<string, mixed> */
    public static function rules(Request $request): array
    {
        if (! $request->has('sizes_form')) {
            return [];
        }
        $side = ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999'];
        $rules = [
            'sizes_on' => ['sometimes', 'boolean'],
            'price_display' => ['nullable', 'in:'.implode(',', array_keys(self::VIEWS))],
            'sizes' => [$request->boolean('sizes_on') ? 'required' : 'nullable', 'array', 'max:'.ProductSize::MAX],
            'sizes.*.id' => ['nullable', 'integer'],
            'sizes.*.name_ar' => ['required', 'string', 'max:80'],
            'sizes.*.name_en' => ['nullable', 'string', 'max:80'],
            'sizes.*.price' => ['required', 'integer', 'min:1', 'max:100000'],
            'sizes.*.old_price' => ['nullable', 'integer', 'max:100000'],
            'sizes.*.discount' => ['nullable', 'in:same,none,own'],
            'sizes.*.discount_percent' => ['nullable', 'integer', 'between:1,'.Product::MAX_DISCOUNT],
            'sizes.*.cost' => ['nullable', 'integer', 'min:0', 'max:'.Product::MAX_COST],
            'sizes.*.sku' => ['nullable', 'string', 'max:60'],
            'sizes.*.stock' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'sizes.*.stock_was' => ['nullable', 'integer', 'min:0'],
            'sizes.*.available' => ['sometimes', 'boolean'],
            'sizes.*.lead_days' => ['nullable', 'integer', 'min:1', 'max:30'],
            'sizes.*.note_ar' => ['nullable', 'string', 'max:300'],
            'sizes.*.note_en' => ['nullable', 'string', 'max:300'],
            'sizes.*.unit' => ['nullable', 'in:'.implode(',', array_keys(Dimensions::UNITS))],
            'sizes.*.images' => ['nullable', 'array'],
            'sizes.*.images.*' => ['string', 'max:500'],
            'size_default' => ['nullable', 'integer'],
            'dims' => ['nullable', 'array'],
            'dims.unit' => ['nullable', 'in:'.implode(',', array_keys(Dimensions::UNITS))],
            'handmade_note' => ['sometimes', 'boolean'],
            'handmade_ar' => ['nullable', 'string', 'max:300'],
            'handmade_en' => ['nullable', 'string', 'max:300'],
            'custom' => ['nullable', 'array'],
            'custom.on' => ['sometimes', 'boolean'],
            'custom.mode' => ['nullable', 'in:'.implode(',', CustomSize::MODES)],
            'custom.per' => [$request->boolean('custom.on') && $request->input('custom.mode') === 'area' ? 'required' : 'nullable', 'integer', 'min:1', 'max:100000'],
            'custom.min' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'custom.extra' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'custom.lead' => ['nullable', 'integer', 'min:1', 'max:30'],
        ];
        foreach (['max_l', 'max_w', 'min_l', 'min_w'] as $k) {
            $rules['custom.'.$k] = ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:'.CustomSize::MAX_SIDE];
        }
        foreach (self::MEASURES as $k) {
            $rules['sizes.*.'.$k] = $rules['dims.'.$k] = $side;
        }

        return $rules;
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        $side = 'رقم أكبر من صفر، وممكن بكسر زي 12.5.';
        $sides = [];
        foreach (self::MEASURES as $k) {
            $sides['sizes.*.'.$k.'.*'] = $sides['dims.'.$k.'.*'] = $side;
        }

        return $sides + [
            'sizes.required' => 'ضيف مقاس واحد على الأقل، أو اقفل «المنتج ده بمقاسات».',
            'sizes.max' => 'أكتر حاجة '.ProductSize::MAX.' مقاس.',
            'sizes.*.name_ar.required' => 'اكتب اسم المقاس.',
            'sizes.*.name_ar.max' => 'الاسم لحد 80 حرف.',
            'sizes.*.name_en.max' => 'الاسم لحد 80 حرف.',
            'sizes.*.price.*' => 'اكتب سعر المقاس، رقم صحيح من 1.',
            'sizes.*.old_price.*' => 'السعر القديم رقم صحيح، أو سيبه فاضي.',
            'sizes.*.discount_percent.*' => 'الخصم رقم صحيح من 1 لـ '.Product::MAX_DISCOUNT.'.',
            'sizes.*.cost.*' => 'التكلفة رقم صحيح من غير كسور، أو سيبها فاضية.',
            'sizes.*.stock.*' => 'العدد رقم صحيح من صفر، أو سيبه فاضي لو بيتعمل بالطلب.',
            'sizes.*.lead_days.*' => 'أيام التجهيز من 1 لـ 30، أو سيبها فاضية.',
            'sizes.*.sku.max' => 'الكود لحد 60 حرف.',
            'sizes.*.note_ar.max' => 'الملاحظة لحد 300 حرف.',
            'sizes.*.note_en.max' => 'الملاحظة لحد 300 حرف.',
            'handmade_ar.max' => 'التنويه لحد 300 حرف.',
            'handmade_en.max' => 'التنويه لحد 300 حرف.',
            'custom.per.*' => 'اكتب سعر المتر المربع، رقم صحيح من 1.',
            'custom.min.*' => 'أقل سعر رقم صحيح، أو سيبه فاضي.',
            'custom.extra.*' => 'المبلغ الإضافي رقم صحيح، أو سيبه فاضي.',
            'custom.lead.*' => 'أيام التجهيز من 1 لـ 30، أو سيبها فاضية.',
            'custom.*.*' => 'رقم بالسنتيمتر من 1 لـ '.CustomSize::MAX_SIDE.'، أو سيبه فاضي.',
        ];
    }

    /** What one field alone can't say: from is not above to, the old price is above the price, no size twice. */
    public static function after(Validator $v): void
    {
        $data = $v->getData();
        if (! isset($data['sizes_form'])) {
            return;
        }
        $fail = function (string $key, string $why) use ($v) {
            if (! $v->errors()->has($key)) {
                $v->errors()->add($key, $why);
            }
        };
        $measures = function (array $row, string $at) use ($fail) {
            foreach (Dimensions::SIDES as $side) {
                [$from, $to] = [$row[$side.'_from'] ?? null, $row[$side.'_to'] ?? null];
                if ($to !== null && $to !== '' && ($from === null || $from === '')) {
                    $fail($at.$side.'_from', 'اكتب «من» الأول، أو سيب الاتنين فاضيين.');
                } elseif (is_numeric($from) && is_numeric($to) && $from > $to) {
                    $fail($at.$side.'_to', '«إلى» لازم تكون أكبر من «من».');
                }
            }
        };
        $measures((array) ($data['dims'] ?? []), 'dims.');
        $names = [];
        foreach ((array) ($data['sizes'] ?? []) as $i => $z) {
            $measures($z, "sizes.$i.");
            if (is_numeric($z['old_price'] ?? null) && is_numeric($z['price'] ?? null) && $z['old_price'] <= $z['price']) {
                $fail("sizes.$i.old_price", 'السعر القديم لازم يكون أكبر من السعر.');
            }
            if (($z['discount'] ?? null) === 'own' && ($z['discount_percent'] ?? '') === '') {
                $fail("sizes.$i.discount_percent", 'اكتب نسبة خصم المقاس.');
            }
            $name = trim((string) ($z['name_ar'] ?? ''));
            if ($name !== '' && isset($names[$name])) {
                $fail("sizes.$i.name_ar", 'فيه مقاس تاني بنفس الاسم.');
            }
            $names[$name] = true;
        }
        $c = (array) ($data['custom'] ?? []);
        foreach (['l', 'w'] as $s) {
            if (is_numeric($c['min_'.$s] ?? null) && is_numeric($c['max_'.$s] ?? null) && $c['min_'.$s] > $c['max_'.$s]) {
                $fail('custom.max_'.$s, 'أكبر مقاس لازم يكون أكبر من أصغر مقاس.');
            }
        }
    }

    /**
     * Splits what was validated: the product's own columns stay, the sizes come out.
     *
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>|null null = the form was not there
     */
    public static function take(Request $request, array &$data): ?array
    {
        $default = $request->input('size_default');
        $sizes = [];
        // in the order they were sent: the validated list puts a size that has no id yet after the ones that do
        foreach (array_keys(array_intersect_key((array) $request->input('sizes', []), $data['sizes'] ?? [])) as $key) {
            $sizes[] = ['is_default' => $default !== null && (string) $key === (string) $default] + $data['sizes'][$key];
        }
        $dims = $data['dims'] ?? [];
        $custom = $data['custom'] ?? [];
        unset($data['sizes'], $data['size_default'], $data['dims'], $data['custom']);
        if (! $request->has('sizes_form')) {
            return null;
        }
        $data['sizes_on'] = $request->boolean('sizes_on');
        $data['price_display'] = $data['price_display'] ?? null;
        $data['dims'] = Dimensions::fromFields($dims);
        $data['handmade_note'] = $request->boolean('handmade_note');
        $data['handmade_ar'] = $data['handmade_ar'] ?? null;
        $data['handmade_en'] = $data['handmade_en'] ?? null;
        $terms = array_filter(array_diff_key($custom, ['on' => 1, 'mode' => 1]), fn ($v) => $v !== null);
        $terms = array_map(fn ($v) => Dimensions::number($v) ?? 0, $terms);
        $on = $request->boolean('custom.on');
        $data['custom_size'] = $on || $terms !== [] ? ['on' => $on, 'mode' => ($custom['mode'] ?? null) === 'area' ? 'area' : 'quote'] + $terms : null;

        return $sizes;
    }

    /**
     * Writes the sizes as the form has them, in its order; one that is not there any more is deleted softly.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{id: int, stock: ?int}> as they stand now, in the form's order: a second save must know the new ones
     */
    public static function save(Product $product, array $rows): array
    {
        $have = ProductSize::query()->where('product_id', $product->id)->lockForUpdate()->get()->keyBy('id');
        $paths = array_combine($product->imageUrls(), array_values($product->images ?? []));
        $out = [];
        foreach ($rows as $i => $r) {
            $size = $have->get((int) ($r['id'] ?? 0)) ?? new ProductSize(['product_id' => $product->id]);
            $size->fill([
                'name_ar' => $r['name_ar'], 'name_en' => $r['name_en'] ?? null,
                ...Dimensions::toFields(Dimensions::fromFields($r)), 'unit' => $r['unit'] ?? 'cm',
                'price' => (int) $r['price'], 'old_price' => $r['old_price'] ?? null,
                'discount_percent' => match ($r['discount'] ?? 'same') {
                    'none' => 0, 'own' => (int) $r['discount_percent'], default => null
                },
                'cost' => $r['cost'] ?? null, 'sku' => $r['sku'] ?? null, 'lead_days' => $r['lead_days'] ?? null,
                'stock' => self::stock($size, $r), 'available' => (bool) ($r['available'] ?? false),
                'images' => array_values(array_filter(array_map(fn ($url) => $paths[$url] ?? null, $r['images'] ?? []))) ?: null,
                'note_ar' => $r['note_ar'] ?? null, 'note_en' => $r['note_en'] ?? null,
                'is_default' => (bool) $r['is_default'], 'sort' => $i,
            ])->save();
            $have->forget($size->id);
            $out[] = ['id' => $size->id, 'stock' => $size->stock];
        }
        $have->each->delete();
        $product->unsetRelation('sizes');

        return $out;
    }

    /** Pieces sold while the form was open stay sold: what the owner added or took is counted on what there is now. */
    private static function stock(ProductSize $size, array $r): ?int
    {
        $typed = isset($r['stock']) ? (int) $r['stock'] : null;
        $was = isset($r['stock_was']) ? (int) $r['stock_was'] : null;

        return $size->exists && $typed !== null && $was !== null && $size->stock !== null ? max(0, $size->stock + $typed - $was) : $typed;
    }
}
