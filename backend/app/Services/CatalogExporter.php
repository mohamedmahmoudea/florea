<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Occasion;
use App\Models\Product;
use App\Models\ProductSize;
use App\Models\Setting;
use App\Support\Ambience;
use App\Support\CustomSize;
use App\Support\Handmade;
use App\Support\MonthlyCode;
use App\Support\Popup;

class CatalogExporter
{
    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $s = Setting::current();
        $categories = Category::query()->where('visible', true)->orderBy('sort')->orderBy('id')->get();

        return [
            'settings' => [
                'whatsapp' => (string) $s->whatsapp,
                'instagram' => (string) $s->instagram,
                'depositPercent' => (int) $s->deposit_percent,
                'governorates' => array_values($s->governorates ?? []),
                // the moving bar: shown, and only the dashboard closes it, unless it says otherwise (null: a row made before the two switches)
                'promo' => ['ar' => (string) $s->promo_ar, 'en' => (string) $s->promo_en,
                    ...($s->promo_on === false ? ['on' => false] : []), ...($s->promo_closable ? ['closable' => true] : [])],
                'theme' => [
                    'mood' => $s->theme['mood'] ?? config('florea.theme.default.mood'),
                    'season' => $s->theme['season'] ?? config('florea.theme.default.season'),
                    'scheme' => $s->theme['scheme'] ?? config('florea.theme.default.scheme'),
                    'hero' => $s->theme['hero'] ?? config('florea.theme.default.hero'),
                ],
                // the first-visit popup (assets/js/offer.js); App\Support\Popup explains the two styles
                'popup' => Popup::forStore($s->popup),
                // how a product in sizes says its price; `from` is the default and is not said
                ...($s->price_display === 'range' ? ['priceView' => 'range'] : []),
            ],
            'categories' => $categories->map(fn ($c) => [
                'id' => $c->id,
                'icon' => $c->icon,
                'ar' => $c->name_ar,
                'en' => $c->name_en,
            ])->values()->all(),
            'products' => Product::query()->with('sizes')
                ->where('visible', true)
                ->whereIn('category_id', $categories->pluck('id'))
                ->orderBy('sort')->orderBy('id')->get()
                ->filter(fn ($p) => ! empty($p->images)) // never public without an image
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'cat' => $p->category_id,
                    'sub' => (string) $p->sub,
                    'ar' => $p->name_ar,
                    'en' => $p->name_en,
                    'dAr' => $p->desc_ar,
                    'dEn' => $p->desc_en,
                    // what the customer pays and the price crossed out; `sale` keeps what the owner typed, so a backup loses nothing
                    'price' => $p->salePrice(),
                    'old' => $p->struckPrice(),
                    ...($p->discount_percent || $p->sized() ? ['sale' => ['percent' => $p->discount_percent, 'price' => (int) $p->price, 'old' => $p->old_price === null ? null : (int) $p->old_price]] : []),
                    'best' => (bool) $p->best,
                    'new' => (bool) $p->is_new,
                    'leadDays' => (int) $p->lead_days,
                    'images' => array_values($p->images ?? []),
                    ...self::extras($p, (string) $s->price_display),
                ])->values()->all(),
            'occasions' => Occasion::query()->orderBy('sort')->orderBy('id')->get()
                ->map(fn ($o) => ['id' => $o->id, 'ar' => $o->name_ar, 'en' => $o->name_en])
                ->values()->all(),
        ];
    }

    /**
     * Sizes, dimensions, the handmade notice and the special size (docs/SIZES.md). A key is there only when it is used, so a product
     * without any of them is written exactly as it always was. The cost and the sku are the shop's own and are never here.
     *
     * @return array<string, mixed>
     */
    private static function extras(Product $p, string $view): array
    {
        $out = [];
        if ($p->sized()) {
            $out['sizes'] = $p->sizes->map(fn (ProductSize $z) => self::size($z, $p->images ?? []))->values()->all();
            $out['priceView'] = $p->price_display ?? ($view === 'range' ? 'range' : 'from');
        }

        return $out + array_filter([
            'dims' => $p->dims ?: null,
            'hand' => Handmade::forStore($p),
            'customSize' => CustomSize::forStore($p->custom_size),
        ]);
    }

    /** @return array<string, mixed> */
    private static function size(ProductSize $z, array $photos): array
    {
        $images = array_values(array_intersect($z->images ?? [], $photos)); // a photo taken off the product is off its sizes

        return array_filter([
            'id' => $z->id,
            'ar' => $z->name_ar,
            'en' => $z->name_en ?: $z->name_ar,
            'dims' => $z->dims(),
            'price' => $z->salePrice(),
        ], fn ($v) => $v !== null) + [
            'old' => $z->struckPrice(),
            // what the owner typed, when it is not what is paid: a backup loses nothing
            ...($z->percent() > 0 || $z->discount_percent !== null ? ['sale' => ['percent' => $z->discount_percent, 'price' => $z->price, 'old' => $z->old_price]] : []),
            'ok' => $z->ok(),
            ...($z->stock !== null ? ['stock' => $z->stock] : []),
            'lead' => $z->leadDays(),
            ...($images ? ['images' => $images] : []),
            ...($z->note_ar ? ['nAr' => $z->note_ar] : []),
            ...($z->note_ar || $z->note_en ? ['nEn' => $z->note_en ?: $z->note_ar] : []),
            ...($z->is_default ? ['def' => true] : []),
        ];
    }

    /**
     * The catalog as the store reads it: with the numbers of «قياس الزيارات والمبيعات», only those that are set (assets/js/measure.js), and «أجواء الموسم» when it is on.
     * The backup file of the repo (toJson) never has them, so a copy of the store somewhere else measures nothing.
     *
     * @param  array<string, mixed>|null  $data  toArray(), when it is at hand
     * @param  bool  $live  this is the API's own answer, not a file kept for later
     * @return array<string, mixed>
     */
    public function forStore(?array $data = null, bool $live = false): array
    {
        $data ??= $this->toArray();
        $s = Setting::current();
        if ($ids = array_filter(['pixel' => $s->pixel_id, 'ga4' => $s->ga4_id])) {
            $data['settings']['tracking'] = $ids;
        }
        // «أجواء الموسم» (assets/ambience/season.js), only when it is on
        if ($ambience = Ambience::forStore($s->ambience)) {
            $data['settings']['ambience'] = $ambience;
        }
        // «كود الخصم الشهري» (assets/js/monthly.js), only while it is on, and never in a copy: next month it would be the wrong code
        if ($live && ($monthly = MonthlyCode::forStore($s))) {
            $data['settings']['monthly'] = $monthly;
        }

        return $data;
    }

    public function toJson(): string
    {
        return $this->encode($this->toArray());
    }

    /**
     * The owner's backup file: the same catalog, and under a product's `own` what is switched off or that the store is never told, so
     * bringing it back loses none of it (CatalogImporter). A product with nothing of the kind has no `own`.
     */
    public function toBackup(): string
    {
        $data = $this->toArray();
        $products = Product::query()->with('sizes')->whereIn('id', array_column($data['products'], 'id'))->get()->keyBy('id');
        foreach ($data['products'] as &$row) {
            $p = $products[$row['id']];
            $own = array_filter([
                'priceView' => $p->price_display,
                'sizes' => $p->sizes_on ? null : $p->sizes->map(fn (ProductSize $z) => self::size($z, $p->images ?? []))->values()->all(),
                // `ok` is false for one that ran out too: these were stopped by hand
                'stopped' => $p->sizes->where('available', false)->pluck('id')->values()->all(),
                'hand' => $p->handmade_note ? null : array_filter(['ar' => $p->handmade_ar, 'en' => $p->handmade_en]),
                'customSize' => CustomSize::on($p->custom_size) ? null : $p->custom_size,
            ]);
            if ($own) {
                $row['own'] = $own;
            }
        }

        return $this->encode($data);
    }

    /** @param array<string, mixed> $data Two-space pretty JSON, unescaped unicode and slashes, trailing newline. */
    public function encode(array $data): string
    {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $json = preg_replace_callback('/^ +/m', fn ($m) => str_repeat(' ', intdiv(strlen($m[0]), 2)), $json);

        return $json."\n";
    }
}
