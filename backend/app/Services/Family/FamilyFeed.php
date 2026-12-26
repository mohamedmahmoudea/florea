<?php

namespace App\Services\Family;

use App\Services\CatalogExporter;
use App\Services\StorePages;
use App\Support\Merchant\MerchantFeed;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/** This store's products in the shape the three shops agreed on. Built from the public catalog, so a hidden product is never here. */
class FamilyFeed
{
    public const LIMIT = 50;

    private const IMAGES = 5;

    public function __construct(private CatalogExporter $catalog, private StorePages $pages) {}

    /** @param list<string>|null $ids */
    public function toArray(string $q = '', ?array $ids = null, int $limit = self::LIMIT, ?string $category = null): array
    {
        $data = $this->catalog->toArray();
        $categories = array_column($data['categories'], null, 'id');
        $words = preg_split('/\s+/u', self::plain($q), -1, PREG_SPLIT_NO_EMPTY);
        $out = [];
        foreach ($data['products'] as $p) {
            $c = $categories[$p['cat']];
            if (($ids !== null && ! in_array($p['id'], $ids, true)) || ($category !== null && $c['id'] !== $category)) {
                continue;
            }
            $text = self::plain("{$p['id']} {$p['ar']} {$p['en']} {$c['ar']} {$c['en']}");
            foreach ($words as $w) {
                if (! str_contains($text, $w)) {
                    continue 2;
                }
            }
            $out[] = [
                'id' => $p['id'],
                'title' => ['ar' => $p['ar'], 'en' => $p['en'] ?: $p['ar']],
                'description' => ['ar' => trim(strip_tags($p['dAr'])), 'en' => trim(strip_tags($p['dEn'] ?: $p['dAr']))],
                'url' => ['ar' => $this->pages->url($p['id']), 'en' => $this->pages->url($p['id'], 'en')],
                'image' => $this->image($p['images'][0]),
                'price' => $p['price'],
                'old_price' => $p['old'] !== null && $p['old'] > $p['price'] ? $p['old'] : null,
                'currency' => 'EGP',
                'available' => MerchantFeed::open($p),
                'category' => ['id' => $c['id'], 'title' => ['ar' => $c['ar'], 'en' => $c['en'] ?: $c['ar']]],
                'kind' => 'handmade',
                'images' => array_map($this->picture(...), array_slice($p['images'], 0, self::IMAGES)),
                'facts' => self::facts($p),
            ];
            if (count($out) >= max(1, min(self::LIMIT, $limit))) {
                break;
            }
        }

        return ['shop' => FamilyShops::me(), 'generated_at' => CarbonImmutable::now()->toIso8601String(), 'products' => $out];
    }

    /** The store's own photos have a 400px copy. An uploaded one is on this host, with its full address already. */
    public function image(string $src): string
    {
        return self::address(self::small($src));
    }

    private static function small(string $src): string
    {
        return (string) preg_replace('/^(assets\/img\/products\/.*)-800\.webp$/', '$1-400.webp', $src);
    }

    private static function address(string $src): string
    {
        return preg_match('#^https?://#i', $src) ? $src : rtrim((string) config('florea.store_url'), '/').'/'.ltrim($src, '/');
    }

    /** One photo: the small copy, and the largest there is. @return array{src: string, w: ?int, h: ?int, full: array{src: string, w: ?int, h: ?int}} */
    private function picture(string $src): array
    {
        $big = $this->uploaded($src) === null ? $src : (string) preg_replace('/-800\.webp$/', '-1200.webp', $src);
        $big = $this->size($big) === [null, null] ? $src : $big;
        $one = fn (string $s) => ['src' => self::address($s)] + array_combine(['w', 'h'], $this->size($s));

        return $one(self::small($src)) + ['full' => $one($big)];
    }

    /** A photo's real size, read from this host's own disk and never over the network; unknown is null. @return array{?int, ?int} */
    private function size(string $src): array
    {
        $up = $this->uploaded($src);
        $file = $up !== null ? Storage::disk('public')->path($up) : (preg_match('#^assets/img/[\w./-]+$#', $src) && ! str_contains($src, '..') ? config('florea.store_dir').'/'.$src : null);
        $size = $file !== null && is_file($file) ? @getimagesize($file) : false;

        return $size && $size[0] > 0 && $size[1] > 0 ? [$size[0], $size[1]] : [null, null];
    }

    /** The path of a photo uploaded from the dashboard, on the public disk; null when it is not one. */
    private function uploaded(string $src): ?string
    {
        $base = rtrim((string) config('app.url'), '/').'/storage/';

        return str_starts_with($src, $base) && preg_match('#^products/[\w./-]+$#', $path = substr($src, strlen($base))) && ! str_contains($path, '..') ? $path : null;
    }

    /** What the store itself says about a piece: its size, when it has one, and how long it takes. Same words as factsOf() in assets/js/family.js. */
    private static function facts(array $p): array
    {
        $say = fn (string $key, callable $with) => ['ar' => strtr(__("family.{$key}", [], 'ar'), $with('ar')), 'en' => strtr(__("family.{$key}", [], 'en'), $with('en'))];
        $sized = in_array($p['sub'], ['small', 'medium', 'large'], true);

        return array_values(array_filter([
            $sized ? $say("size_{$p['sub']}", fn () => []) : null,
            $p['leadDays'] > 0 ? $say('ready', fn ($lang) => [':days' => StorePages::days($p['leadDays'], $lang)]) : null,
        ]));
    }

    /** Arabic is typed many ways: without marks, and with one shape for أ إ آ, ى and ة. Same idea as the store's own search. */
    private static function plain(string $s): string
    {
        $s = (string) preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', mb_strtolower($s));

        return strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه']);
    }
}
