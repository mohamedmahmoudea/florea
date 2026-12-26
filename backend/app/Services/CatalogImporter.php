<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Occasion;
use App\Models\Product;
use App\Models\ProductSize;
use App\Models\Setting;
use App\Support\CustomSize;
use App\Support\Dimensions;
use App\Support\Handmade;
use App\Support\Popup;
use Illuminate\Support\Facades\DB;

class CatalogImporter
{
    /** @param array<string, mixed> $catalog Same shape as data/catalog.json */
    public function import(array $catalog): void
    {
        DB::transaction(function () use ($catalog) {
            $s = $catalog['settings'] ?? [];
            $theme = $s['theme'] ?? config('florea.theme.default');
            $fields = [
                'whatsapp' => $s['whatsapp'] ?? '201000000000',
                'instagram' => $s['instagram'] ?? '',
                'deposit_percent' => $s['depositPercent'] ?? 50,
                'governorates' => $s['governorates'] ?? [],
                'promo_ar' => $s['promo']['ar'] ?? '',
                'promo_en' => $s['promo']['en'] ?? '',
                'promo_on' => $s['promo']['on'] ?? true,
                'promo_closable' => $s['promo']['closable'] ?? false,
                'theme' => $theme,
                // a catalog.json without a popup (the older backups) keeps the default one
                'popup' => isset($s['popup']) ? Popup::normalize($s['popup']) : null,
                'price_display' => $view = ($s['priceView'] ?? null) === 'range' ? 'range' : 'from',
            ];
            $setting = Setting::query()->first();
            $setting ? $setting->update($fields) : Setting::create($fields);

            foreach (array_values($catalog['categories'] ?? []) as $i => $c) {
                Category::updateOrCreate(['id' => $c['id']], [
                    'icon' => $c['icon'] ?? null,
                    'name_ar' => $c['ar'],
                    'name_en' => $c['en'],
                    'sort' => $i,
                ]);
            }

            foreach (array_values($catalog['products'] ?? []) as $i => $p) {
                $product = Product::withTrashed()->updateOrCreate(['id' => $p['id']], [
                    'category_id' => $p['cat'],
                    'sub' => ($p['sub'] ?? '') ?: null,
                    'name_ar' => $p['ar'],
                    'name_en' => $p['en'],
                    'desc_ar' => $p['dAr'] ?? '',
                    'desc_en' => $p['dEn'] ?? '',
                    // a product with a percent off carries the typed prices in `sale` (CatalogExporter)
                    'price' => $p['sale']['price'] ?? $p['price'],
                    'old_price' => isset($p['sale']) ? $p['sale']['old'] : ($p['old'] ?? null),
                    'discount_percent' => $p['sale']['percent'] ?? null,
                    'best' => (bool) ($p['best'] ?? false),
                    'is_new' => (bool) ($p['new'] ?? false),
                    'lead_days' => $p['leadDays'] ?? 3,
                    'images' => array_values($p['images'] ?? []),
                    'sort' => $i,
                    // a file without sizes is from a day the product had none: they are switched off, never deleted
                    'sizes_on' => ! empty($p['sizes']),
                    'price_display' => $p['own']['priceView'] ?? (isset($p['priceView']) && $p['priceView'] !== $view ? $p['priceView'] : null),
                    'dims' => $p['dims'] ?? null,
                    ...Handmade::fromStore($p['hand'] ?? null),
                    // what the owner's backup keeps though it is switched off (CatalogExporter::toBackup)
                    ...(isset($p['own']['hand']) ? ['handmade_ar' => $p['own']['hand']['ar'] ?? null, 'handmade_en' => $p['own']['hand']['en'] ?? null] : []),
                    'custom_size' => isset($p['customSize']) ? CustomSize::fromStore($p['customSize']) : ($p['own']['customSize'] ?? null),
                ]);
                if ($sizes = ($p['sizes'] ?? null) ?: ($p['own']['sizes'] ?? null)) {
                    $this->sizes($product, array_values($sizes), $p['own']['stopped'] ?? []);
                }
            }

            foreach (array_values($catalog['occasions'] ?? []) as $i => $o) {
                Occasion::updateOrCreate(['id' => $o['id']], [
                    'name_ar' => $o['ar'],
                    'name_en' => $o['en'],
                    'sort' => $i,
                ]);
            }
        });
    }

    /**
     * The sizes as the file has them, each on its own row by its id. What the file never carries (the cost, the sku) stays on the row;
     * a size the file does not know is deleted softly, as from the product's page.
     *
     * @param  list<array<string, mixed>>  $sizes
     * @param  list<int>  $stopped  the ones stopped by hand, when the file says
     */
    private function sizes(Product $product, array $sizes, array $stopped): void
    {
        $kept = [];
        foreach ($sizes as $i => $z) {
            $row = ProductSize::withTrashed()->where('product_id', $product->id)->find($z['id']) ?? new ProductSize(['product_id' => $product->id]);
            if (! $row->exists && ! ProductSize::withTrashed()->whereKey($z['id'])->exists()) {
                $row->id = $z['id']; // the bags and the old orders know it by this number
            }
            $stock = $z['stock'] ?? null;
            $row->fill([
                'name_ar' => $z['ar'],
                'name_en' => ($z['en'] ?? $z['ar']) === $z['ar'] ? null : $z['en'],
                ...Dimensions::toFields($z['dims'] ?? null),
                'price' => $z['sale']['price'] ?? $z['price'],
                'old_price' => isset($z['sale']) ? $z['sale']['old'] : ($z['old'] ?? null),
                'discount_percent' => $z['sale']['percent'] ?? null,
                'stock' => $stock,
                'available' => ! in_array($z['id'], $stopped, true) && (($z['ok'] ?? true) || $stock === 0),
                'lead_days' => ($z['lead'] ?? $product->lead_days) === $product->lead_days ? null : $z['lead'],
                'images' => empty($z['images']) ? null : array_values($z['images']),
                'note_ar' => $z['nAr'] ?? null,
                'note_en' => ($z['nEn'] ?? null) === ($z['nAr'] ?? null) ? null : $z['nEn'],
                'is_default' => (bool) ($z['def'] ?? false),
                'sort' => $i,
                'deleted_at' => null,
            ])->save();
            $kept[] = $row->id;
        }
        ProductSize::query()->where('product_id', $product->id)->whereNotIn('id', $kept)->get()->each->delete();
    }
}
