<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Occasion;
use App\Models\Product;
use App\Models\Setting;
use App\Support\Ambience;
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
                'promo' => ['ar' => (string) $s->promo_ar, 'en' => (string) $s->promo_en],
                'theme' => [
                    'mood' => $s->theme['mood'] ?? config('florea.theme.default.mood'),
                    'season' => $s->theme['season'] ?? config('florea.theme.default.season'),
                    'scheme' => $s->theme['scheme'] ?? config('florea.theme.default.scheme'),
                    'hero' => $s->theme['hero'] ?? config('florea.theme.default.hero'),
                ],
                // the first-visit popup (assets/js/offer.js); App\Support\Popup explains the two styles
                'popup' => Popup::forStore($s->popup),
            ],
            'categories' => $categories->map(fn ($c) => [
                'id' => $c->id,
                'icon' => $c->icon,
                'ar' => $c->name_ar,
                'en' => $c->name_en,
            ])->values()->all(),
            'products' => Product::query()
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
                    ...($p->discount_percent ? ['sale' => ['percent' => (int) $p->discount_percent, 'price' => (int) $p->price, 'old' => $p->old_price === null ? null : (int) $p->old_price]] : []),
                    'best' => (bool) $p->best,
                    'new' => (bool) $p->is_new,
                    'leadDays' => (int) $p->lead_days,
                    'images' => array_values($p->images ?? []),
                ])->values()->all(),
            'occasions' => Occasion::query()->orderBy('sort')->orderBy('id')->get()
                ->map(fn ($o) => ['id' => $o->id, 'ar' => $o->name_ar, 'en' => $o->name_en])
                ->values()->all(),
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

    /** @param array<string, mixed> $data Two-space pretty JSON, unescaped unicode and slashes, trailing newline. */
    public function encode(array $data): string
    {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $json = preg_replace_callback('/^ +/m', fn ($m) => str_repeat(' ', intdiv(strlen($m[0]), 2)), $json);

        return $json."\n";
    }
}
