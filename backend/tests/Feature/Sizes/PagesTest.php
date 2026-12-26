<?php

namespace Tests\Feature\Sizes;

use App\Services\StorePages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The size in the store's written pages, their data for Google, llms.txt, the shopping feed and the sister shops' feed. */
class PagesTest extends TestCase
{
    use RefreshDatabase, SizeFixtures;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $this->sizedProduct();
        $this->dir = storage_path('framework/testing/sizes-'.getmypid());
        foreach (['assets/img/og', 'en', 'faq'] as $folder) {
            File::ensureDirectoryExists($this->dir.'/'.$folder);
        }
        foreach (['product.html', 'en/product.html', 'index.html', 'faq/index.html'] as $file) {
            File::copy(base_path('../'.$file), $this->dir.'/'.$file);
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function page(string $folder = ''): string
    {
        app(StorePages::class)->build($this->dir);

        return File::get("{$this->dir}/{$folder}products/bouquet-tulip.html");
    }

    private function offers(string $html): array
    {
        preg_match('/id="ld-product">(.*?)<\/script>/s', $html, $m);

        return json_decode($m[1], true)['offers'];
    }

    public function test_the_page_lists_the_sizes_and_offers_each_one(): void
    {
        $this->large->update(['stock' => 0]);
        $html = $this->page();
        $this->assertStringContainsString('<small class="from">يبدأ من</small>', $html);
        $this->assertStringContainsString('<bdi>(25–30 × 15 سم)</bdi>', $html);
        $this->assertStringContainsString('<dt>كبير</dt><dd>غير متوفر</dd>', $html);

        $o = $this->offers($html);
        $this->assertSame(['AggregateOffer', 150, 300, 3, 'https://schema.org/InStock'], [$o['@type'], $o['lowPrice'], $o['highPrice'], $o['offerCount'], $o['availability']]);
        $this->assertSame([[150, 3, 'InStock'], [300, 5, 'InStock'], [450, 9, 'OutOfStock']],
            array_map(fn ($z) => [$z['price'], $z['deliveryLeadTime']['value'], basename($z['availability'])], $o['offers']));

        $en = $this->page('en/');
        $this->assertStringContainsString('<small class="from">From</small>', $en);
        $this->assertStringContainsString('Not available', $en);
        $this->assertStringContainsString('المقاسات: صغير (25–30 × 15 سم) 150 EGP، متوسط 300 EGP، كبير غير متوفر.', File::get($this->dir.'/products/llms-full.txt'));
    }

    public function test_a_product_whose_sizes_all_ran_out_is_out_of_stock_unless_a_special_size_is_made(): void
    {
        $this->product->sizes()->update(['available' => false]);
        $html = $this->page();
        $o = $this->offers($html);
        $this->assertSame(['https://schema.org/OutOfStock', 150, 450], [$o['availability'], $o['lowPrice'], $o['highPrice']]);
        $this->assertSame(['https://schema.org/OutOfStock'], array_values(array_unique(array_column($o['offers'], 'availability'))));
        $this->assertStringContainsString('<g:availability>out of stock</g:availability>', File::get($this->dir.'/products/feed.xml'));

        $this->product->update(['custom_size' => ['on' => true, 'mode' => 'quote']]);
        $this->assertSame('https://schema.org/InStock', $this->offers($this->page())['availability']);
    }

    public function test_the_range_view_and_one_price_for_all(): void
    {
        $this->product->update(['price_display' => 'range']);
        $this->assertStringContainsString('<bdi class="range">150 – 450 ج.م.', $this->page());
        $this->assertStringContainsString("<bdi class=\"range\">EGP\u{A0}150 – 450</bdi>", File::get($this->dir.'/en/products/bouquet-tulip.html'));
        foreach ([$this->small, $this->medium, $this->large] as $z) {
            $z->update(['price' => 200]);
        }
        $html = $this->page();
        $this->assertStringNotContainsString('class="range"', $html);
        $this->assertStringNotContainsString('class="from"', $html);
    }

    public function test_a_product_with_one_size_shows_its_dimensions_and_notice(): void
    {
        $this->product->update(['sizes_on' => false]);
        $plain = $this->page();
        $this->assertStringNotContainsString('class="dims"', $plain);
        $this->assertSame(['Offer', 590], [$this->offers($plain)['@type'], $this->offers($plain)['price']]);

        $this->product->update(['dims' => ['unit' => 'cm', 'l' => [25, 30], 'w' => [15]], 'handmade_note' => true, 'handmade_ar' => 'شغل <b>إيد</b>', 'custom_size' => ['on' => true, 'mode' => 'quote']]);
        $html = $this->page();
        $this->assertStringContainsString('من 25 إلى 30 سم', $html);
        $this->assertStringContainsString('<p class="hand-note">شغل &lt;b&gt;إيد&lt;/b&gt;</p>', $html);
        $this->assertStringContainsString('<b>اطلب مقاس خاص</b> اكتب المقاس اللي محتاجه', $html);
    }

    public function test_the_shopping_feed_and_the_sister_shops_see_the_from_price(): void
    {
        $family = fn () => $this->getJson('/family/v1/products.json?ids=bouquet-tulip')->assertOk()->json('products.0');
        $this->assertSame([150, true], [$family()['price'], $family()['available']]);
        $this->product->sizes()->update(['available' => false]);
        $this->product->touch();
        cache()->flush();
        $this->assertFalse($family()['available']);
    }

    public function test_every_product_of_the_family_feed_carries_its_description_in_both_languages(): void
    {
        $this->product->update(['desc_ar' => 'بوكيه <b>توليب</b> كروشيه', 'desc_en' => '']);
        $all = $this->getJson('/family/v1/products.json?limit=500')->assertOk()->json('products');
        foreach ($all as $p) {
            $this->assertSame(['ar', 'en'], array_keys($p['description']), $p['id']);
            $this->assertIsString($p['description']['ar']);
        }
        $this->assertSame(['ar' => 'بوكيه توليب كروشيه', 'en' => 'بوكيه توليب كروشيه'], collect($all)->firstWhere('id', 'bouquet-tulip')['description']);
    }
}
