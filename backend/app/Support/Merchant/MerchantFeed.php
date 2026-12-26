<?php

namespace App\Support\Merchant;

/**
 * /feeds/products.xml: every product of the store, in Arabic, for Google Merchant Center and Meta's catalogue. `id` is the
 * product's own id, the one assets/js/measure.js sends, and the prices are the ones the catalog gives the store.
 * App\Services\StorePages writes it beside the product pages. A product with no price or no photo is left out.
 */
final class MerchantFeed
{
    /**
     * @param  array<string, mixed>  $data  catalog, as CatalogExporter gives it
     * @param  callable(string): string  $link  product id => its page
     * @param  callable(string): string  $photo  photo => its address in the file
     */
    public static function xml(array $data, string $store, string $description, callable $link, callable $photo): string
    {
        return FeedXml::render((string) config('florea.brand_ar'), $store, $description, self::items($data, $link, $photo));
    }

    /** @return list<array<string, string|int|list<string>|null>> */
    public static function items(array $data, callable $link, callable $photo): array
    {
        $categories = array_column($data['categories'], 'ar', 'id');
        $items = [];
        foreach ($data['products'] as $p) {
            if ($p['price'] <= 0 || $p['images'] === []) {
                continue;
            }
            $photos = array_map($photo, array_slice($p['images'], 0, 1 + FeedXml::MORE_IMAGES));
            $items[] = [
                'id' => $p['id'],
                'title' => FeedXml::text($p['ar'], FeedXml::TITLE),
                'description' => FeedXml::text($p['dAr'], FeedXml::DESCRIPTION) ?: FeedXml::text($p['ar'], FeedXml::DESCRIPTION),
                'link' => $link($p['id']),
                'image_link' => $photos[0],
                'additional_image_link' => array_slice($photos, 1),
                // made when it is ordered: «in stock» is the files' word for "can be ordered now", as on the page (productLd)
                // (a product in sizes is one item at its lowest price: the store's id, and the one measure.js sends, is the product's)
                'availability' => self::open($p) ? 'in stock' : 'out of stock',
                ...FeedXml::prices((int) $p['price'], $p['old'] === null ? null : (int) $p['old']),
                'condition' => 'new',
                'brand' => (string) config('florea.brand_ar'),
                'identifier_exists' => 'no', // handmade: there is no barcode
                'product_type' => $categories[$p['cat']] ?? null,
                'max_handling_time' => $p['leadDays'] ?: null,
            ];
        }

        return $items;
    }

    /** Can it be ordered now: always, unless it is sold in sizes that all ran out. @param array<string, mixed> $p */
    public static function open(array $p): bool
    {
        return ! isset($p['sizes']) || isset($p['customSize']) || in_array(true, array_column($p['sizes'], 'ok'), true);
    }
}
