<?php

namespace Tests\Feature\Sizes;

use App\Models\Product;
use App\Models\ProductSize;
use App\Models\Setting;
use App\Services\CatalogExporter;
use App\Services\CatalogImporter;
use App\Support\Dimensions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** What the store is told about a product in sizes, and that nothing changes for the rest. */
class CatalogTest extends TestCase
{
    use RefreshDatabase, SizeFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sizedProduct();
    }

    public function test_the_product_says_its_cheapest_size_and_lists_them_all(): void
    {
        $this->large->update(['available' => false, 'is_default' => true, 'images' => ['assets/img/products/bouquet-tulip-square.webp'], 'note_ar' => 'للسرير الكبير']);
        $p = $this->inStore();

        $this->assertSame([150, null, 'from'], [$p['price'], $p['old'], $p['priceView']]);
        $this->assertSame(['id' => $this->small->id, 'ar' => 'صغير', 'en' => 'Small', 'dims' => ['unit' => 'cm', 'l' => [25, 30], 'w' => [15]], 'price' => 150, 'old' => null, 'ok' => true, 'lead' => 3], $p['sizes'][0]);
        $this->assertSame([3, 5, true], [$p['sizes'][1]['stock'], $p['sizes'][1]['lead'], $p['sizes'][1]['ok']]);
        $this->assertSame(['id' => $this->large->id, 'ar' => 'كبير', 'en' => 'كبير', 'price' => 450, 'old' => null, 'ok' => false, 'stock' => 1, 'lead' => 9,
            'images' => ['assets/img/products/bouquet-tulip-square.webp'], 'nAr' => 'للسرير الكبير', 'nEn' => 'للسرير الكبير', 'def' => true], $p['sizes'][2]);
        $this->assertStringNotContainsString('cost', json_encode($p));
    }

    public function test_the_from_price_skips_a_size_that_cannot_be_ordered(): void
    {
        $this->small->update(['available' => false]);
        $this->assertSame(300, $this->inStore()['price']);

        $this->medium->update(['stock' => 0]);
        $this->assertSame(450, $this->inStore()['price']);

        $this->large->update(['stock' => 0]); // none can be ordered: the cheapest of all
        $this->assertSame(150, $this->inStore()['price']);
    }

    public function test_a_size_takes_the_products_discount_unless_it_has_its_own_or_none(): void
    {
        $this->product->update(['discount_percent' => 15]);
        $this->medium->update(['discount_percent' => 0]);
        $this->large->update(['discount_percent' => 33, 'old_price' => 600]);
        $sizes = $this->inStore()['sizes'];

        $this->assertSame([127, 150], [$sizes[0]['price'], $sizes[0]['old']]); // 22.5 off, rounded up to 23 as Product::salePrice()
        $this->assertSame([300, null], [$sizes[1]['price'], $sizes[1]['old']]);
        $this->assertSame([301, 600], [$sizes[2]['price'], $sizes[2]['old']]);
        $this->assertSame([127, 150], [$this->inStore()['price'], $this->inStore()['old']]);
        $this->assertSame(590, Product::find('bouquet-tulip')->price); // what the owner typed is never touched
    }

    public function test_a_product_without_sizes_is_written_byte_for_byte_as_before(): void
    {
        // sizes that are switched off, and a switch with no size under it, are both «no sizes»
        $this->product->update(['sizes_on' => false, 'cost' => null, 'lead_days' => 4]);
        Product::find('bouquet-rose')->update(['sizes_on' => true]);

        $this->assertSame(str_replace("\r\n", "\n", file_get_contents(base_path('../data/catalog.json'))), app(CatalogExporter::class)->toJson());
    }

    public function test_the_price_view_is_the_products_own_or_the_shops(): void
    {
        Setting::current()->update(['price_display' => 'range']);
        $this->assertSame('range', $this->inStore()['priceView']);
        $this->product->update(['price_display' => 'from']);
        $this->assertSame('from', $this->inStore()['priceView']);
    }

    public function test_dimensions_notice_and_special_size_work_without_sizes(): void
    {
        $this->product->update(['sizes_on' => false, 'dims' => ['unit' => 'mm', 'h' => [12.5], 'd' => [20, 22]], 'handmade_note' => true, 'handmade_en' => 'Made by hand.',
            'custom_size' => ['on' => true, 'mode' => 'area', 'per' => 600, 'min' => 450, 'extra' => 0, 'max_l' => 200, 'lead' => 12]]);
        $p = $this->inStore();

        $this->assertArrayNotHasKey('sizes', $p);
        $this->assertArrayNotHasKey('priceView', $p);
        $this->assertSame(['unit' => 'mm', 'h' => [12.5], 'd' => [20, 22]], $p['dims']);
        $this->assertSame('Made by hand.', $p['hand']['en']);
        $this->assertStringContainsString('مصنوعة يدويًا', $p['hand']['ar']);
        $this->assertSame(['mode' => 'area', 'per' => 600, 'min' => 450, 'extra' => 0, 'maxL' => 200, 'lead' => 12], $p['customSize']);

        $this->product->update(['custom_size' => ['on' => false] + $this->product->custom_size]);
        $this->assertArrayNotHasKey('customSize', $this->inStore());
    }

    public function test_dimensions_in_words(): void
    {
        $dims = Dimensions::fromFields(['length_from' => '25.00', 'length_to' => '30.00', 'width_from' => '15.50', 'diameter_from' => 20, 'unit' => 'cm']);

        $this->assertSame('25–30 × 15.5 سم، قطر 20 سم', Dimensions::text($dims));
        $this->assertSame('25–30 × 15.5 cm, diameter 20 cm', Dimensions::text($dims, 'en'));
        $this->assertSame(['الطول' => 'من 25 إلى 30 سم', 'العرض' => '15.5 سم', 'القطر' => '20 سم'], Dimensions::rows($dims));
        $this->assertSame('', Dimensions::text(null));
        $this->assertNull(Dimensions::fromFields(['unit' => 'cm', 'length_from' => null]));
        $this->assertSame($dims, Dimensions::fromFields(Dimensions::toFields($dims)));
    }

    public function test_a_backup_brings_the_sizes_back_as_they_were(): void
    {
        Setting::current()->update(['price_display' => 'range']);
        $this->product->update(['discount_percent' => 10, 'price_display' => 'from', 'dims' => ['unit' => 'cm', 'l' => [5]], 'handmade_note' => true, 'handmade_ar' => 'شغل إيد', 'custom_size' => ['on' => true, 'mode' => 'quote', 'max_w' => 90]]);
        $this->small->update(['discount_percent' => 0, 'sku' => 'S-1']);
        $this->large->update(['is_default' => true, 'old_price' => 700, 'note_en' => 'Big']);
        $file = app(CatalogExporter::class)->toJson();

        // since the backup: a price changed, a size deleted, another added
        $this->small->update(['price' => 1, 'discount_percent' => 50]);
        $this->large->delete();
        $this->addSize(['name_ar' => 'جديد', 'price' => 5]);
        $this->product->update(['price' => 9, 'sizes_on' => false, 'dims' => null]);
        Setting::current()->update(['price_display' => 'from']);
        app(CatalogImporter::class)->import(json_decode($file, true));

        $this->assertSame($file, app(CatalogExporter::class)->toJson());
        $this->assertSame([60, 'S-1', 150], array_values($this->small->refresh()->only(['cost', 'sku', 'price']))); // the file never had the cost: it stays
        $this->assertSame(['صغير', 'متوسط', 'كبير'], ProductSize::query()->orderBy('sort')->pluck('name_ar')->all());

        // and into an empty shop, on the same numbers
        ProductSize::withTrashed()->forceDelete();
        app(CatalogImporter::class)->import(json_decode($file, true));
        $this->assertSame($file, app(CatalogExporter::class)->toJson());
    }

    public function test_an_old_backup_switches_the_sizes_off_and_deletes_nothing(): void
    {
        app(CatalogImporter::class)->import(json_decode(file_get_contents(base_path('../data/catalog.json')), true));

        $this->assertFalse($this->product->refresh()->sizes_on);
        $this->assertSame(3, ProductSize::count());
    }

    public function test_the_owners_backup_keeps_what_is_switched_off(): void
    {
        $this->small->update(['available' => false, 'stock' => 0]); // stopped by hand, and none left
        $this->medium->update(['stock' => 0]);
        $terms = ['on' => false, 'mode' => 'area', 'per' => 900, 'min' => 200];
        $this->product->update(['price_display' => 'from', 'handmade_note' => false, 'handmade_ar' => 'كلام مقفول', 'custom_size' => $terms]);
        $public = app(CatalogExporter::class)->toJson();
        $this->assertStringNotContainsString('كلام مقفول', $public);
        $this->assertStringNotContainsString('"own"', $public);

        foreach ([true, false] as $on) {
            $this->product->refresh()->update(['sizes_on' => $on]);
            $file = app(CatalogExporter::class)->toBackup();
            $this->product->update(['price_display' => null, 'handmade_ar' => null, 'custom_size' => null, 'sizes_on' => ! $on]);
            $this->small->fresh()->update(['available' => true]);
            $this->large->fresh()->delete();

            app(CatalogImporter::class)->import(json_decode($file, true));

            $p = Product::findOrFail($this->product->id);
            $this->assertSame([$on, 'from', false, 'كلام مقفول', 3], [$p->sizes_on, $p->price_display, $p->handmade_note, $p->handmade_ar, $p->sizes->count()]);
            $this->assertEquals($terms, $p->custom_size);
            $this->assertSame([false, true, true], $p->sizes->pluck('available')->all());
            $this->assertSame($file, app(CatalogExporter::class)->toBackup());
        }
    }
}
