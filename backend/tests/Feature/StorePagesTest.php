<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\CatalogExporter;
use App\Services\StorePages;
use App\Support\IndexNow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class StorePagesTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Artisan::call('florea:import-catalog');
        $this->dir = storage_path('framework/testing/store-'.getmypid());
        File::ensureDirectoryExists($this->dir.'/assets/img/og');
        File::ensureDirectoryExists($this->dir.'/en');
        File::ensureDirectoryExists($this->dir.'/faq');
        foreach (['product.html', 'en/product.html', 'index.html', 'faq/index.html'] as $file) {
            File::copy(base_path('../'.$file), $this->dir.'/'.$file);
        }
        File::put($this->dir.'/assets/img/og/bouquet-tulip.jpg', 'x');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function build(): array
    {
        return app(StorePages::class)->build($this->dir);
    }

    private function page(string $id, string $folder = ''): string
    {
        return File::get("{$this->dir}/{$folder}products/{$id}.html");
    }

    /** @return array<string, array<string, mixed>> the page's JSON-LD blocks by type */
    private function ld(string $html): array
    {
        preg_match_all('/<script type="application\/ld\+json"[^>]*>(.*?)<\/script>/s', $html, $m);

        return collect($m[1])->map(fn ($json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR))->keyBy('@type')->all();
    }

    public function test_a_product_page_says_everything_without_javascript(): void
    {
        $this->assertSame(Product::count(), $this->build()['pages']);

        $p = Product::find('bouquet-tulip');
        $url = config('florea.store_url').'/products/bouquet-tulip.html';
        $html = $this->page('bouquet-tulip');

        $this->assertSame(1, substr_count($html, '<h1>'));
        $this->assertStringContainsString("<h1>{$p->name_ar}</h1>", $html);
        $this->assertStringContainsString("<title>{$p->name_ar} هاند ميد | فلوريا</title>", $html);
        $this->assertStringContainsString('<link rel="canonical" href="'.$url.'">', $html);
        $this->assertStringContainsString('<meta property="og:image" content="'.config('florea.store_url').'/assets/img/og/bouquet-tulip.jpg?v='.substr(md5('x'), 0, 8).'">', $html);
        $this->assertStringContainsString($p->desc_ar, $html);
        $this->assertStringContainsString('<base href="../">', $html);
        $this->assertStringContainsString('<meta name="robots" content="index, follow, max-image-preview:large">', $html);
        $this->assertStringNotContainsString('noindex', $html);
        $this->assertStringContainsString('href="products/bouquet-tulip.html#main"', $html);
        $this->assertStringContainsString('data-product="bouquet-tulip"', $html);
        $this->assertSame(4, substr_count($html, '<article class="card">'));

        preg_match('/id="ld-product">(.*?)<\/script>/s', $html, $m);
        $ld = json_decode($m[1], true);
        $this->assertSame($p->price, $ld['offers']['price']);
        $this->assertSame('EGP', $ld['offers']['priceCurrency']);
        $this->assertSame($url, $ld['url']);
        // an availability Google reads, and the making time said in the data and on the page
        $this->assertSame('https://schema.org/InStock', $ld['offers']['availability']);
        $this->assertSame($p->lead_days, $ld['offers']['deliveryLeadTime']['value']);
        $this->assertStringContainsString('<p class="pdp-made">بيتنفذ بالطلب، وبيجهز في حوالي '.StorePages::days($p->lead_days, 'ar').'</p>', $html);
        // the same words in the store's own code, which has a second one for a product whose sizes all ran out
        $this->assertStringContainsString('availability: `https://schema.org/${sizesOf(p) && !p.customSize && !p.sizes.some(s => s.ok) ? "OutOfStock" : "InStock"}`', File::get(base_path('../assets/js/product.js')));
        // the preload asks for the same file the first photo will pick
        $this->assertSame(1, substr_count($html, 'rel="preload" as="image"'));
        preg_match('/imagesrcset="([^"]*)" imagesizes="([^"]*)"/', $html, $preload);
        $this->assertStringContainsString("srcset=\"{$preload[1]}\" sizes=\"{$preload[2]}\" alt=", $html);
    }

    public function test_every_photo_of_the_catalog_says_what_it_shows(): void
    {
        $alts = json_decode(File::get(base_path('../data/alts.json')), true);
        $used = [];
        foreach (app(CatalogExporter::class)->toArray()['products'] as $p) {
            foreach (['ar', 'en'] as $lang) {
                $own = array_map(fn ($i) => StorePages::alt($p, $lang, $i), array_keys($p['images']));
                $this->assertSame($own, array_unique($own), $p['id']);
                foreach ($own as $alt) {
                    $this->assertStringNotContainsString(' · ', $alt, "{$p['id']}: a photo without a text in data/alts.json");
                }
            }
            array_push($used, ...$p['images']);
        }
        $this->assertSame([], array_diff(array_keys($alts), $used));
    }

    public function test_every_product_has_an_english_twin_and_each_names_the_other(): void
    {
        $this->build();
        $p = Product::find('bouquet-tulip');
        $store = config('florea.store_url');
        $ar = $this->page($p->id);
        $en = $this->page($p->id, 'en/');

        $this->assertCount(Product::count(), File::glob($this->dir.'/en/products/*.html'));
        foreach ([$ar, $en] as $html) {
            $this->assertStringContainsString('<link rel="alternate" hreflang="ar" href="'.$store.'/products/bouquet-tulip.html">', $html);
            $this->assertStringContainsString('<link rel="alternate" hreflang="en" href="'.$store.'/en/products/bouquet-tulip.html">', $html);
            $this->assertStringContainsString('<link rel="alternate" hreflang="x-default" href="'.$store.'/products/bouquet-tulip.html">', $html);
            $this->assertStringContainsString('data-path="products/bouquet-tulip.html"', $html);
        }
        $this->assertStringContainsString('id="lang-btn" href="en/products/bouquet-tulip.html"', $ar);

        $this->assertStringContainsString('<html lang="en" dir="ltr"', $en);
        $this->assertStringContainsString("<h1>{$p->name_en}</h1>", $en);
        $this->assertStringContainsString("<title>{$p->name_en}, handmade | Floréa</title>", $en);
        $this->assertStringContainsString('<link rel="canonical" href="'.$store.'/en/products/bouquet-tulip.html">', $en);
        $this->assertSame(1, substr_count($en, '<base '));
        $this->assertStringContainsString('<base href="../../">', $en);
        $this->assertStringContainsString('id="lang-btn" href="./products/bouquet-tulip.html"', $en);
        $this->assertStringContainsString('href="en/products/bouquet-tulip.html#main"', $en);
        $this->assertStringContainsString('<bdi>EGP'."\u{A0}".number_format($p->price).'</bdi>', $en);
        $this->assertStringNotContainsString('noindex', $en);
        preg_match('/<main.*<\/main>/s', $en, $main);
        $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $main[0]);
        $this->assertDoesNotMatchRegularExpression('/href="(?:\.\/|products\/)/', $main[0]);
    }

    public function test_structured_data_has_no_dangling_reference(): void
    {
        $this->build();
        foreach (['', 'en/'] as $folder) {
            $ld = $this->ld($this->page('bouquet-tulip', $folder));
            $this->assertEqualsCanonicalizing(['OnlineStore', 'Product', 'BreadcrumbList'], array_keys($ld));
            $this->assertStringEndsWith('/#store', $ld['OnlineStore']['@id']);
            // the template names the live store; both use the same address there
            $this->assertSame('/#store', substr($ld['Product']['offers']['seller']['@id'], strlen(config('florea.store_url'))));
            // no shipping or return figures until the store publishes them
            $this->assertArrayNotHasKey('shippingDetails', $ld['Product']['offers']);
            $this->assertArrayNotHasKey('hasMerchantReturnPolicy', $ld['Product']['offers']);
        }
    }

    public function test_photos_and_price_read_well_without_the_page_around_them(): void
    {
        Product::find('bouquet-tulip')->update(['price' => 1640, 'desc_ar' => 'توليب وردي.']);
        $this->build();
        $html = $this->page('bouquet-tulip');

        $this->assertStringContainsString('alt="'.Product::find('bouquet-tulip')->name_ar.': توليب وردي"', $html);
        $this->assertStringContainsString('<bdi>1,640 ج.م. <small aria-hidden="true">(١٬٦٤٠)</small></bdi>', $html);
        $this->assertSame(1640, $this->ld($html)['Product']['offers']['price']);

        $long = ['ar' => 'ورد', 'dAr' => str_repeat('وردة كبيرة ', 10).'. '.str_repeat('كلام ', 20)];
        $this->assertStringNotContainsString('كلام', StorePages::alt($long, 'ar'));
        $this->assertSame('ورد · ٢', StorePages::alt($long, 'ar', 1));
    }

    public function test_text_is_escaped(): void
    {
        Product::find('bouquet-tulip')->update(['name_ar' => '<b>"x"</b> $1', 'desc_ar' => '</script><script>alert(1)</script>']);
        $this->build();
        $html = $this->page('bouquet-tulip');

        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringContainsString('<h1>&lt;b&gt;&quot;x&quot;&lt;/b&gt; $1</h1>', $html);
        $this->assertStringNotContainsString('<script>alert', File::get($this->dir.'/index.html'));
    }

    public function test_a_listing_and_an_uploaded_photo_are_shared_as_a_full_size_card(): void
    {
        File::ensureDirectoryExists($this->dir.'/assets/img/products');
        $uploaded = storage_path('app/public/products/share-test-800.webp');
        File::ensureDirectoryExists(dirname($uploaded));
        $photo = imagecreatetruecolor(80, 100);
        imagewebp($photo, $uploaded);
        foreach (Product::all()->flatMap(fn (Product $p) => $p->images)->unique() as $image) {
            File::ensureDirectoryExists(dirname($this->dir.'/'.$image));
            File::copy($uploaded, $this->dir.'/'.$image);
        }
        Product::factory()->create(['id' => 'rose-box', 'category_id' => Category::first()->id, 'images' => ['https://admin.floreahandmade.com/storage/products/share-test-800.webp']]);
        $this->build();

        $used = [];
        foreach (['products/rose-box.html', 'en/products/rose-box.html', 'collections/bouquets/index.html', 'guides/index.html'] as $page) {
            $html = File::get($this->dir.'/'.$page);
            $this->assertSame(1, preg_match('#<meta property="og:image" content="'.preg_quote(config('florea.store_url')).'/(products/share/(\w+\.jpg))">#', $html, $m), $page);
            $this->assertStringContainsString('<meta property="og:image:width" content="1200">', $html);
            $this->assertStringContainsString('<meta property="og:image:type" content="image/jpeg">', $html);
            $this->assertStringContainsString('/'.$m[1].'">', $html);
            $this->assertSame([1200, 630], array_slice(getimagesize($this->dir.'/'.$m[1]), 0, 2));
            $used[] = $m[2];
        }
        preg_match('/<title>(.*?)<\/title>/', $this->page('rose-box'), $title);
        $this->assertStringContainsString('<meta property="og:image:alt" content="'.$title[1].'">', $this->page('rose-box'));

        // a card nobody shows any more is removed, the others stay
        File::put($this->dir.'/products/share/old.jpg', 'x');
        $this->build();
        File::delete($uploaded);
        $this->assertFileDoesNotExist($this->dir.'/products/share/old.jpg');
        $this->assertFileExists($this->dir.'/products/share/'.$used[2]);
    }

    public function test_a_long_description_is_cut_on_a_sentence_for_search_results(): void
    {
        $first = 'وردة شنيل كبيرة بلون هادي، ملفوفة في ورق كريمي وشريطة ستان، ومعاها كارت بكلامك تكتبه زي ما تحب.';
        $this->assertSame($first, StorePages::summary($first.' '.str_repeat('كلام زيادة ', 12).'.'));
        $this->assertSame('جملة قصيرة.', StorePages::summary('جملة قصيرة.'));
        $long = StorePages::summary(str_repeat('كلمة ', 60));
        $this->assertLessThanOrEqual(160, mb_strlen($long));
        $this->assertStringEndsWith('كلمة…', $long);
    }

    public function test_an_uploaded_photo_is_the_share_image_without_wrong_dimensions(): void
    {
        $photo = 'https://admin.floreahandmade.com/storage/products/x-800.webp';
        Product::factory()->create(['id' => 'rose-box', 'category_id' => Category::first()->id, 'images' => [$photo]]);
        $this->build();

        $this->assertStringContainsString('<meta property="og:image" content="'.$photo.'">', $this->page('rose-box'));
        $this->assertStringNotContainsString('og:image:width', $this->page('rose-box'));
    }

    public function test_hidden_products_lose_their_page_and_unchanged_files_are_left_alone(): void
    {
        $this->build();
        $this->assertSame([], $this->build()['changed']);

        Product::find('frame-classic')->update(['visible' => false]);
        $result = $this->build();

        $this->assertSame(1, $result['removed']);
        $this->assertFileDoesNotExist($this->dir.'/products/frame-classic.html');
        $this->assertContains(config('florea.store_url').'/products/frame-classic.html', $result['changed']);
        $this->assertStringNotContainsString('/frame-classic.html', File::get($this->dir.'/products/sitemap.xml'));
        $this->assertFileDoesNotExist($this->dir.'/en/products/frame-classic.html');
        $this->assertContains(config('florea.store_url').'/en/products/frame-classic.html', $result['changed']);
        $this->assertStringNotContainsString('/frame-classic.html', File::get($this->dir.'/products/llms.txt').File::get($this->dir.'/products/llms-full.txt'));
    }

    public function test_a_changed_template_stops_the_build_instead_of_publishing_empty_pages(): void
    {
        File::put($this->dir.'/product.html', '<html><head></head></html>');
        $this->expectException(RuntimeException::class);
        $this->build();
    }

    public function test_llms_txt_is_an_index_and_llms_full_txt_is_the_catalog(): void
    {
        Setting::current()->update(['whatsapp' => '201000000000']);
        $this->build();
        $store = config('florea.store_url');
        $index = File::get($this->dir.'/products/llms.txt');
        $full = File::get($this->dir.'/products/llms-full.txt');
        $p = Product::find('bouquet-tulip');

        foreach (StorePages::PATHS as $path => $name) {
            $this->assertStringContainsString("[{$name}]({$store}/{$path})", $index);
            $this->assertStringContainsString("{$store}/en/{$path}", $index);
        }
        $this->assertStringContainsString("{$store}/llms-full.txt", $index);
        $this->assertStringContainsString("]({$store}/collections/{$p->category_id}/)", $index);
        $this->assertStringContainsString("]({$store}/occasions/graduation/)", $index);
        $this->assertStringNotContainsString('?cat=', $index);
        $this->assertLessThan(strlen($full) / 3, strlen($index));

        $this->assertStringContainsString("[{$p->name_ar}]({$store}/products/bouquet-tulip.html): {$p->price} EGP", $full);
        $this->assertSame(Product::count(), substr_count($full, "]({$store}/products/"));
        $this->assertStringContainsString('### الورد بيدبل؟', $full);
        foreach ([$index, $full] as $txt) {
            $this->assertStringContainsString('فلوريا للورد والهدايا هاند ميد / Floréa Handmade Flowers & Gifts', $txt);
            $this->assertStringNotContainsString('wa.me', $txt); // the placeholder number is never published
            $this->assertStringContainsString('من 2 لـ 10 أيام بعد العربون', $txt);
        }

        Setting::current()->update(['whatsapp' => '201112223334']);
        $this->build();
        $this->assertStringContainsString('https://wa.me/201112223334', File::get($this->dir.'/products/llms.txt'));
    }

    public function test_every_category_with_products_has_a_page_of_its_own(): void
    {
        $result = $this->build();
        $store = config('florea.store_url');
        $categories = Category::whereIn('id', Product::where('visible', true)->pluck('category_id'))->pluck('id');
        $this->assertGreaterThan(10, $categories->count());
        foreach ($categories as $id) {
            $this->assertFileExists("{$this->dir}/collections/{$id}/index.html");
            $this->assertFileExists("{$this->dir}/en/collections/{$id}/index.html");
        }
        $this->assertContains("{$store}/collections/bouquets/", $result['changed']);
        $this->assertSame(count(glob($this->dir.'/collections/*/index.html')) + count(glob($this->dir.'/occasions/*/index.html')), $result['collections']);

        $html = File::get($this->dir.'/collections/bouquets/index.html');
        $own = Product::where('category_id', 'bouquets')->where('visible', true)->orderBy('sort')->get();
        $this->assertSame(1, substr_count($html, '<h1>'));
        $this->assertStringContainsString('<h1>بوكيهات ورد شنيل</h1>', $html);
        $this->assertStringContainsString('<title>بوكيهات ورد شنيل هاند ميد في مصر | فلوريا</title>', $html);
        $this->assertStringContainsString('<link rel="canonical" href="'.$store.'/collections/bouquets/">', $html);
        $this->assertStringContainsString('<link rel="alternate" hreflang="en" href="'.$store.'/en/collections/bouquets/">', $html);
        $this->assertStringContainsString('<link rel="alternate" hreflang="x-default" href="'.$store.'/collections/bouquets/">', $html);
        $this->assertStringContainsString('<meta name="robots" content="index, follow, max-image-preview:large">', $html);
        $this->assertStringContainsString('<meta property="og:url" content="'.$store.'/collections/bouquets/">', $html);
        $this->assertStringContainsString('<meta property="og:type" content="website">', $html);
        $this->assertStringContainsString('<base href="../../">', $html);
        $this->assertStringContainsString('data-path="collections/bouquets/"', $html);
        $this->assertStringContainsString('href="en/collections/bouquets/"', $html);
        $this->assertStringContainsString('assets/js/collection.js', $html);
        $this->assertStringNotContainsString('assets/js/product.js', $html);
        // every product is there with its link, photo and price, and nothing of the template's own product part is left
        foreach ($own as $p) {
            $this->assertStringContainsString('<h3><a href="./products/'.$p->id.'.html">'.e($p->name_ar).'</a></h3>', $html);
        }
        $this->assertSame($own->count(), substr_count($html, '<article class="card">'));
        $this->assertSame($own->count(), substr_count($html, ' width="800" height="1000">'));
        $this->assertStringNotContainsString('id="pdp"', $html);
        $this->assertStringContainsString('id="small"', $html); // the category's own groups, which the menu links to
        $this->assertStringContainsString('href="collections/bouquets/#small"', $html);

        $ld = $this->ld($html);
        $this->assertSame(['فلوريا', 'بوكيهات ورد شنيل'], array_column($ld['BreadcrumbList']['itemListElement'], 'name'));
        $this->assertSame("{$store}/collections/bouquets/", $ld['BreadcrumbList']['itemListElement'][1]['item']);
        $this->assertSame($own->count(), $ld['ItemList']['numberOfItems']);
        $this->assertSame($own->map(fn ($p) => "{$store}/products/{$p->id}.html")->all(), array_column($ld['ItemList']['itemListElement'], 'url'));
        $this->assertSame("{$store}/collections/bouquets/", $ld['CollectionPage']['url']);
        $this->assertArrayHasKey('OnlineStore', $ld); // what CollectionPage.about points to

        $en = File::get($this->dir.'/en/collections/bouquets/index.html');
        $this->assertStringContainsString('<html lang="en" dir="ltr"', $en);
        $this->assertStringContainsString('<h1>Chenille flower bouquets</h1>', $en);
        $this->assertStringContainsString('<base href="../../../">', $en);
        $this->assertStringContainsString('<link rel="canonical" href="'.$store.'/en/collections/bouquets/">', $en);
        $this->assertStringContainsString('<h3><a href="en/products/bouquet-tulip.html">', $en);

        // a category on one of the menu's joined shelves sits under it, and the shelf lists its categories
        $shawls = $this->ld(File::get($this->dir.'/collections/shawls/index.html'));
        $this->assertSame(["{$store}/", "{$store}/collections/handmade-crochet/", "{$store}/collections/shawls/"], array_column($shawls['BreadcrumbList']['itemListElement'], 'item'));
        $this->assertStringContainsString('<h3 class="col-group" id="shawls"><a href="./collections/shawls/">', File::get($this->dir.'/collections/handmade-crochet/index.html'));

        // every page has its own title and description
        $heads = collect(glob($this->dir.'/{collections,occasions}/*/index.html', GLOB_BRACE))->map(function ($file) {
            preg_match('/<title>(.*?)<\/title>.*?<meta name="description" content="(.*?)">/s', File::get($file), $m);

            return $m[1].'|'.$m[2];
        });
        $this->assertSame($heads->count(), $heads->unique()->count());
    }

    public function test_an_occasion_page_lists_the_products_that_name_the_occasion(): void
    {
        $this->build();
        $store = config('florea.store_url');
        $html = File::get($this->dir.'/occasions/graduation/index.html');
        $this->assertStringContainsString('<h1>بوكيهات وهدايا تخرج</h1>', $html);
        $this->assertStringContainsString('<link rel="canonical" href="'.$store.'/occasions/graduation/">', $html);
        foreach (['bouquet-cap', 'rose-sheaf', 'photo-grad', 'medal-cap'] as $id) {
            $this->assertStringContainsString('href="./products/'.$id.'.html"', $html);
        }
        $this->assertStringNotContainsString('products/bouquet-tulip.html', $html);
        $this->assertFileDoesNotExist($this->dir.'/occasions/just-because/index.html'); // no product names it

        // the owner writes the occasion in a product's description: it joins the page
        Product::find('bouquet-tulip')->update(['desc_ar' => 'توليب شنيل، هدية تخرّج حلوة.']);
        $this->build();
        $this->assertStringContainsString('products/bouquet-tulip.html', File::get($this->dir.'/occasions/graduation/index.html'));

        // too few products left: the page goes, in both languages
        Product::whereNotIn('id', ['bouquet-cap', 'bouquet-tulip'])->update(['desc_ar' => 'x', 'name_ar' => 'x']);
        $changed = $this->build()['changed'];
        $this->assertFileDoesNotExist($this->dir.'/occasions/graduation/index.html');
        $this->assertDirectoryDoesNotExist($this->dir.'/en/occasions/graduation');
        $this->assertContains("{$store}/occasions/graduation/", $changed);
    }

    public function test_a_hidden_category_loses_its_page_and_a_new_one_gets_a_plain_text(): void
    {
        $this->build();
        Category::find('frames')->update(['visible' => false]);
        Category::create(['id' => 'candles', 'name_ar' => 'شموع', 'name_en' => 'Candles', 'sort' => 99, 'visible' => true]);
        Product::find('bouquet-tulip')->update(['category_id' => 'candles']);
        $this->build();

        $this->assertDirectoryDoesNotExist($this->dir.'/collections/frames');
        $this->assertDirectoryDoesNotExist($this->dir.'/en/collections/frames');
        $html = File::get($this->dir.'/collections/candles/index.html');
        $this->assertStringContainsString('<h1>شموع</h1>', $html);
        $this->assertStringContainsString('<title>شموع هاند ميد | فلوريا</title>', $html);
        $this->assertStringContainsString('products/bouquet-tulip.html', $html);
        $this->assertStringNotContainsString('href="./collections/frames/">', $html); // the menu still names it: .htaccess sends that link home
    }

    /** product.js replaces the static text when it starts: the two must read the same. */
    public function test_static_text_matches_the_page_script(): void
    {
        $js = File::get(base_path('../assets/js/product.js')).File::get(base_path('../assets/js/common.js'));
        foreach (['ar', 'en'] as $lang) {
            foreach (trans('store', [], $lang) as $key => $text) {
                foreach (preg_split('/:(?:percent|days)/', $text) as $part) {
                    $this->assertStringContainsString($part, $js, "lang/{$lang}/store.php: {$key}");
                }
            }
        }
        $this->assertSame(array_keys(trans('store', [], 'ar')), array_keys(trans('store', [], 'en')));
    }

    public function test_a_dashboard_change_rebuilds_the_pages_on_the_live_store_only(): void
    {
        $edit = fn () => $this->actingAs(User::factory()->create())->post('/admin/products/bouquet-tulip/toggle', ['field' => 'best']);
        $edit();
        $this->assertFileDoesNotExist($this->dir.'/products/sitemap.xml');

        config(['florea.live_pages' => true, 'florea.store_dir' => $this->dir]);
        (new AppServiceProvider($this->app))->boot();
        $edit()->assertSessionHasNoErrors();
        $this->assertFileExists($this->dir.'/products/sitemap.xml');
        $this->assertFileExists($this->dir.'/products/bouquet-tulip.html');
        $this->assertFileExists($this->dir.'/en/products/bouquet-tulip.html');
        Http::assertNothingSent();
    }

    public function test_the_chosen_look_is_written_for_the_first_paint(): void
    {
        $file = $this->dir.'/products/theme.js';
        $this->build();
        $this->assertSame('window.flLive={"mood":"romantic","season":"none","scheme":"auto","hero":"calm"};'."\n", File::get($file));

        config(['florea.live_pages' => true, 'florea.store_dir' => $this->dir]);
        (new AppServiceProvider($this->app))->boot();
        $this->actingAs(User::factory()->create())->put('/admin/theme', ['mood' => 'romantic', 'season' => 'none', 'scheme' => 'auto', 'hero' => 'bloom'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('"hero":"bloom"', File::get($file));
    }

    public function test_the_store_fallback_copy_of_the_catalog_follows_the_dashboard(): void
    {
        $file = $this->dir.'/products/catalog.json';
        $this->build();
        $this->assertSame(app(CatalogExporter::class)->toJson(), File::get($file));

        config(['florea.live_pages' => true, 'florea.store_dir' => $this->dir]);
        (new AppServiceProvider($this->app))->boot();
        $best = fn () => collect(json_decode(File::get($file), true)['products'])->firstWhere('id', 'bouquet-tulip')['best'];
        $before = $best();
        $this->actingAs(User::factory()->create())->post('/admin/products/bouquet-tulip/toggle', ['field' => 'best'])->assertSessionHasNoErrors();
        $this->assertSame(! $before, $best());
        $this->assertSame(app(CatalogExporter::class)->toJson(), File::get($file));
    }

    public function test_indexnow_gets_changed_pages_in_production_only(): void
    {
        IndexNow::submit(['https://x.test/a']);
        Http::assertNothingSent();

        $this->app['env'] = 'production';
        $this->artisan('florea:build-pages', ['--dir' => $this->dir])->assertSuccessful();
        Http::assertSent(fn ($r) => $r['key'] === File::get($this->dir.'/products/indexnow.txt') && in_array(config('florea.store_url').'/products/bouquet-tulip.html', $r['urlList'], true));
    }
}
