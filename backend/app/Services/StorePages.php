<?php

namespace App\Services;

use App\Models\Product;
use App\Services\Family\FamilyLooks;
use App\Services\Family\FamilyShops;
use App\Services\Family\FamilyView;
use App\Support\Dimensions;
use App\Support\Fmt;
use App\Support\IndexNow;
use App\Support\Merchant\FeedPhoto;
use App\Support\Merchant\MerchantFeed;
use App\Support\ShareCard;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * The store is static HTML, so search engines, chat previews and AI crawlers (none of which run its JavaScript) would
 * see an empty product page. This writes what they need next to the store's files, from the dashboard's catalog:
 *
 * - `products/{id}.html`: the real product page (product.html with the product's text, price, photos and meta tags in it)
 * - `en/products/{id}.html`: the same page in English, from en/product.html
 * - `collections/{slug}/index.html` and `occasions/{id}/index.html` (and their English twins): the category and occasion
 *   pages, each with its own title and text and the products it lists (StoreCollections decides which pages exist)
 * - `guides/index.html` and `guides/{slug}/index.html` (and their English twins): the guides (StoreGuides, texts in data/guides/)
 * - `family/index.html` and `family/bundles/{slug}/index.html` (and their English twins): «عائلة المتاجر» (docs/FAMILY.md), only
 *   while there is something to show
 * - `products/sitemap.xml`, `llms.txt` (an index), `llms-full.txt` (the whole catalog) and the IndexNow key, served from the root by .htaccess
 * - `products/feed.xml`: the products file of Google Merchant Center and Meta's catalogue, served as /feeds/products.xml, and
 *   `products/photos/`: its pictures as JPEG
 * - `products/catalog.json`: the same JSON as /api/catalog, read by the store when the API does not answer
 *
 * All these folders are generated, so they are not in git. They are rebuilt on every deploy (`florea:build-pages`) and after
 * every catalog change in the dashboard (AppServiceProvider). A missing page falls back to product.html?id= (.htaccess).
 * The other pages (home, /faq/, /about/, /how-to-order/, /privacy/) and both templates are written by scripts/build-pages.mjs.
 */
class StorePages
{
    public const FOLDER = 'products';

    /** Pages with an address of their own besides the products, the same in both languages (PATHS in scripts/build-pages.mjs). */
    public const PATHS = ['' => 'الرئيسية', 'faq/' => 'أسئلة شائعة', 'about/' => 'عن فلوريا', 'how-to-order/' => 'إزاي تطلب', 'privacy/' => 'الخصوصية'];

    /** Set in the old demo catalog: not a real number, so it is never published as a contact. */
    private const PLACEHOLDER_WHATSAPP = '201000000000';

    /** @var list<string> share cards the pages of this build use */
    private array $cards = [];

    public function __construct(private CatalogExporter $catalog, private StoreCollections $collections, private FamilyView $family, private StoreGuides $guides) {}

    /**
     * @param  string  $dir  folder that holds product.html
     * @return array{pages: int, removed: int, collections: int, guides: int, changed: list<string>} pages and removed count products, collections counts category and occasion pages; changed = public URLs that are new or different
     */
    public function build(string $dir): array
    {
        $this->cards = [];
        $data = $this->catalog->toArray();
        $keep = array_map(fn ($p) => $p['id'].'.html', $data['products']);
        $listings = $this->collections->all($data);
        $guides = $this->guides->all($data, $listings);
        $family = $this->family();
        $removed = 0;
        $changed = [];
        // English first: an Arabic page sends visitors who chose English to its twin, so the twin must exist by then
        foreach (['en', 'ar'] as $lang) {
            $file = $dir.'/'.$this->prefix($lang).'product.html';
            $template = @file_get_contents($file);
            if ($template === false) {
                throw new RuntimeException("{$file} not found");
            }
            $out = $dir.'/'.$this->prefix($lang).self::FOLDER;
            if (! is_dir($out) && ! mkdir($out, 0755) && ! is_dir($out)) {
                throw new RuntimeException("Cannot create {$out}");
            }
            foreach ($data['products'] as $product) {
                if ($this->write($out.'/'.$product['id'].'.html', $this->page($template, $product, $data, $dir, $lang, $family))) {
                    $changed[] = $this->url($product['id'], $lang);
                }
            }
            foreach (glob($out.'/*.html') ?: [] as $old) {
                if (! in_array(basename($old), $keep, true)) {
                    unlink($old);
                    $removed += $lang === 'ar' ? 1 : 0;
                    $changed[] = $this->url(basename($old, '.html'), $lang);
                }
            }

            foreach ($listings as $c) {
                $folder = $dir.'/'.$this->prefix($lang).$c['path'];
                if (! is_dir($folder) && ! mkdir($folder, 0755, true) && ! is_dir($folder)) {
                    throw new RuntimeException("Cannot create {$folder}");
                }
                if ($this->write($folder.'index.html', $this->collectionPage($template, $c, $dir, $listings, $guides, $data, $lang))) {
                    $changed[] = $this->pageUrl($c['path'], $lang);
                }
            }
            $changed = [...$changed, ...$this->guidePages($dir, $template, $guides, $data, $lang), ...$this->familyPages($dir, $template, $family, $data, $lang)];
            // a category that was hidden or emptied, an occasion no product names any more, a guide that was taken out
            foreach ([StoreCollections::COLLECTIONS, StoreCollections::OCCASIONS, StoreGuides::GUIDES] as $kind) {
                foreach (glob($dir.'/'.$this->prefix($lang).$kind.'/*', GLOB_ONLYDIR) ?: [] as $old) {
                    $path = $kind.'/'.basename($old).'/';
                    if (! in_array($path, array_column([...$listings, ...$guides], 'path'), true)) {
                        @unlink($old.'/index.html');
                        @rmdir($old);
                        $changed[] = $this->pageUrl($path, $lang);
                    }
                }
            }
        }

        $out = $dir.'/'.self::FOLDER;
        $this->write($out.'/sitemap.xml', $this->sitemap($dir));
        $this->write($out.'/llms.txt', $this->llms($data));
        $this->write($out.'/llms-full.txt', $this->llmsFull($data, $dir));
        $this->write($out.'/indexnow.txt', IndexNow::key());
        // the store's fallback when the API is down (assets/js/data.js): the live catalog, so it is never older than the
        // last dashboard change. data/catalog.json in the repo stays the last resort (refreshed by «حدّث النسخة الاحتياطية»)
        $this->write($out.'/catalog.json', $this->catalog->encode($this->catalog->forStore($data)));
        $this->write($out.'/feed.xml', $this->feed($data, $dir));
        foreach (glob($out.'/share/*.jpg') ?: [] as $old) {
            if (! in_array(basename($old), $this->cards, true)) {
                @unlink($old);
            }
        }
        // read in the <head> of the home page, so the first visit already opens with the chosen look
        $this->write($out.'/theme.js', 'window.flLive='.json_encode($data['settings']['theme']).";\n");

        return ['pages' => count($keep), 'removed' => $removed, 'collections' => count($listings), 'guides' => count($guides), 'changed' => $changed];
    }

    /**
     * The products file. Its pictures are JPEG copies beside it (Meta asks for JPEG or PNG), made once per photo.
     *
     * @param  array<string, mixed>  $data  catalog
     */
    private function feed(array $data, string $dir): string
    {
        $folder = $dir.'/'.self::FOLDER.'/photos';
        $kept = [];
        $photo = function (string $image) use ($dir, $folder, &$kept): string {
            $file = self::photoFile($dir, $image);
            if (! str_ends_with($image, '.webp') || ! is_file($file)) {
                return $this->absolute($image);
            }
            $name = basename($image, '.webp').'-'.substr(sha1($image.'|'.filesize($file)), 0, 8).'.jpg';
            if (! is_file($folder.'/'.$name) && ! FeedPhoto::convert($file, $folder.'/'.$name)) {
                return $this->absolute($image);
            }
            $kept[] = $name;

            return $this->store().'/'.self::FOLDER.'/photos/'.$name;
        };
        $xml = MerchantFeed::xml($data, $this->store().'/', 'متجر مصري لورد الشنيل والهدايا الهاند ميد.', fn (string $id) => $this->url($id), $photo);
        foreach (glob($folder.'/*.jpg') ?: [] as $old) {
            if (! in_array(basename($old), $kept, true)) {
                @unlink($old);
            }
        }

        return $xml;
    }

    /** The store's own photo, or one uploaded from the dashboard. */
    public static function photoFile(string $dir, string $image): string
    {
        return preg_match('#^https?://[^/]+/storage/(products/[\w/-]+\.webp)$#', $image, $m) ? Storage::disk('public')->path($m[1]) : $dir.'/'.$image;
    }

    /**
     * The picture a shared link of a page shows (ShareCard), made once per set of photos, beside the product pages: the first
     * photo whole in the middle and the next two at its sides. Null when the first one is not a photo kept here.
     *
     * @param  list<string>  $images
     */
    private function card(string $dir, array $images): ?string
    {
        $files = array_map(fn (string $image) => self::photoFile($dir, $image), array_slice(array_values(array_unique($images)), 0, 3));
        if ($files === [] || ! is_file($files[0])) {
            return null;
        }
        $files = array_values(array_filter($files, is_file(...)));
        $name = substr(sha1(implode('|', [ShareCard::VERSION, ...array_map(fn (string $file) => basename($file).filesize($file), $files)])), 0, 16).'.jpg';
        $folder = $dir.'/'.self::FOLDER.'/share';
        if (! is_file($folder.'/'.$name)) {
            $jpeg = self::draw($files, $dir);
            if ($jpeg === null) {
                return null;
            }
            if (! is_dir($folder) && ! mkdir($folder, 0755, true) && ! is_dir($folder)) {
                throw new RuntimeException("Cannot create {$folder}");
            }
            $this->write($folder.'/'.$name, $jpeg);
        }
        $this->cards[] = $name;

        return $this->store().'/'.self::FOLDER.'/share/'.$name;
    }

    /** @param  list<string>  $files */
    private static function draw(array $files, string $dir): ?string
    {
        return ShareCard::photos($files, [247, 239, 231], $dir.'/assets/icons/app-regular-512.png');
    }

    /**
     * The share card of a product, drawn from its first photo: what its page gives, before the page is written again.
     *
     * @param  list<string>  $images
     */
    public function productCard(string $dir, array $images): ?string
    {
        return $images === [] ? null : self::draw([self::photoFile($dir, $images[0])], $dir);
    }

    /** A page's share picture in its <head>: a card has a known size, any other photo has its own proportions. */
    private function sharePicture(string $html, ?string $card, string $photo, string $title): string
    {
        $tags = ['property="og:image"' => $card ?? $photo, 'name="twitter:image"' => $card ?? $photo, 'property="og:image:alt"' => $title];
        foreach ($tags as $attribute => $value) {
            $html = $this->swap($html, '/<meta '.preg_quote($attribute, '/').' content="[^"]*">/', "<meta {$attribute} content=\"".e($value).'">');
        }

        return $card !== null ? $html : $this->swap($html, '/(?:<meta property="og:image:(?:width|height|type)" content="[^"]*">\s*){3}/', '');
    }

    public function url(string $id, string $lang = 'ar'): string
    {
        return $this->store().'/'.$this->prefix($lang).self::FOLDER.'/'.rawurlencode($id).'.html';
    }

    /** A page that is a folder: "collections/bouquets/" */
    public function pageUrl(string $path, string $lang = 'ar'): string
    {
        return $this->store().'/'.$this->prefix($lang).$path;
    }

    private function prefix(string $lang): string
    {
        return $lang === 'en' ? 'en/' : '';
    }

    /** @param  string|null  $dir  folder that holds the store's pages: the file date of a text page is its lastmod */
    public function sitemap(?string $dir = null): string
    {
        $dir ??= (string) config('florea.store_dir');
        $data = $this->catalog->toArray();
        $ids = array_column($data['products'], 'images', 'id');
        $dates = Product::query()->whereIn('id', array_keys($ids))->get(['id', 'updated_at'])->keyBy('id');
        $e = fn (string $s) => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        // both languages are listed, and each entry names the whole set
        $entry = function (string $ar, string $en, ?string $date, string $image = '') use ($e): string {
            $links = '';
            foreach (['ar' => $ar, 'en' => $en, 'x-default' => $ar] as $code => $href) {
                $links .= '<xhtml:link rel="alternate" hreflang="'.$code.'" href="'.$e($href).'"/>';
            }
            $rest = ($date ? "<lastmod>{$date}</lastmod>" : '').$links
                .($image ? '<image:image><image:loc>'.$e($image).'</image:loc></image:image>' : '')."</url>\n";

            return '  <url><loc>'.$e($ar).'</loc>'.$rest.'  <url><loc>'.$e($en).'</loc>'.$rest;
        };

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">'."\n";
        foreach (array_keys(self::PATHS) as $path) {
            $time = @filemtime($dir.'/'.$path.'index.html');
            $xml .= $entry($this->store().'/'.$path, $this->store().'/en/'.$path, $time ? date('Y-m-d', $time) : null);
        }
        // a listing page changes when one of its products does, and so does a guide (or when its text is edited)
        $listings = $this->collections->all($data);
        $latest = fn (array $products) => collect($products)->map(fn ($p) => $dates[$p['id']]->updated_at ?? null)->filter()->max();
        if ($guides = $this->guides->all($data, $listings)) {
            $xml .= $entry($this->pageUrl('guides/'), $this->pageUrl('guides/', 'en'), max(array_column($guides, 'updated')));
        }
        foreach ($guides as $g) {
            $xml .= $entry($this->pageUrl($g['path']), $this->pageUrl($g['path'], 'en'), max($g['updated'], (string) $latest($g['products'])?->toDateString()), $this->absolute($g['cover']['images'][0]));
        }
        foreach ($listings as $c) {
            $date = $latest($c['products']);
            $xml .= $entry($this->pageUrl($c['path']), $this->pageUrl($c['path'], 'en'), $date?->toDateString(), $this->absolute($c['products'][0]['images'][0]));
        }
        $family = $this->family();
        if ($family['on'] && $family['campaign']) {
            $xml .= $entry($this->pageUrl('family/'), $this->pageUrl('family/', 'en'), null);
        }
        foreach ($ids as $id => $images) {
            $date = $dates[$id]->updated_at ?? null;
            $xml .= $entry($this->url($id), $this->url($id, 'en'), $date?->toDateString(), $this->absolute($images[0]));
        }

        return $xml.'</urlset>'."\n";
    }

    /**
     * What an AI assistant needs to answer about the store, and where to find the rest.
     *
     * @param  array<string, mixed>  $data  catalog
     */
    public function llms(array $data): string
    {
        $out = [...$this->about($data), '', '## الصفحات', ''];
        foreach (self::PATHS as $path => $name) {
            $out[] = "- [{$name}]({$this->store()}/{$path})، وبالإنجليزي: {$this->store()}/en/{$path}";
        }
        $out[] = '- [تتبّع طلبك]('.$this->store().'/track.html): بكود الطلب ورقم الموبايل.';
        $out[] = '- [الكتالوج كامل]('.$this->store().'/llms-full.txt): كل منتج بسعره ووصفه ورابطه، والأسئلة الشائعة بإجاباتها.';
        $out[] = '- كل منتج ليه صفحة إنجليزي بنفس الاسم تحت '.$this->store().'/en/'.self::FOLDER.'/';

        array_push($out, '', '## الأقسام', '');
        foreach ($data['categories'] as $category) {
            $prices = array_column(array_filter($data['products'], fn ($p) => $p['cat'] === $category['id']), 'price');
            if ($prices === []) {
                continue;
            }
            $range = min($prices) === max($prices) ? min($prices) : 'من '.min($prices).' لـ '.max($prices);
            $out[] = "- [{$this->line($category['ar'])}]({$this->pageUrl(StoreCollections::categoryPath($category['id']))}): "
                ."{$this->line($category['en'])}. عدد المنتجات ".count($prices)."، والسعر {$range} EGP.";
        }

        $listings = $this->collections->all($data);
        $occasions = array_filter($listings, fn ($c) => $c['kind'] === StoreCollections::OCCASIONS);
        if ($occasions !== []) {
            array_push($out, '', '## هدايا حسب المناسبة', '');
            foreach ($occasions as $c) {
                $out[] = "- [{$this->line($c['name']['ar'])}]({$this->pageUrl($c['path'])}): {$this->line($c['name']['en'])}. عدد المنتجات ".count($c['products']).'.';
            }
        }

        if ($guides = $this->guides->all($data, $listings)) {
            $index = $this->guides->index()['ar'];
            array_push($out, '', '## الدليل', '', "- [{$index['h1']}]({$this->pageUrl('guides/')}): كل الأدلة في صفحة واحدة.");
            foreach ($guides as $g) {
                $out[] = "- [{$this->line($g['ar']['h1'])}]({$this->pageUrl($g['path'])}): {$this->line($g['ar']['description'])}";
            }
        }

        $best = array_values(array_filter($data['products'], fn ($p) => $p['best']));
        if ($best !== []) {
            array_push($out, '', '## الأكثر طلباً', '', ...array_map($this->productLine(...), $best));
        }

        return implode("\n", $out)."\n";
    }

    /** @param array<string, mixed> $data catalog @param string $dir folder that holds faq/index.html */
    public function llmsFull(array $data, string $dir): string
    {
        $out = [...$this->about($data), '- الملف المختصر: '.$this->store().'/llms.txt'];
        foreach ($data['categories'] as $category) {
            $own = array_values(array_filter($data['products'], fn ($p) => $p['cat'] === $category['id']));
            if ($own !== []) {
                array_push($out, '', "## {$this->line($category['ar'])} ({$this->line($category['en'])})", '', ...array_map($this->productLine(...), $own));
            }
        }

        if ($faq = $this->faq($dir)) {
            array_push($out, '', '## أسئلة شائعة');
            foreach ($faq as [$question, $answer]) {
                array_push($out, '', "### {$question}", '', $answer);
            }
        }

        return implode("\n", $out)."\n";
    }

    /**
     * The head of both files. The city stays out until the store gives it (docs/HOSTING.md).
     *
     * @param  array<string, mixed>  $data  catalog
     * @return list<string>
     */
    private function about(array $data): array
    {
        $s = $data['settings'];
        $phone = preg_replace('/\D/', '', $s['whatsapp']);
        $host = parse_url($this->store(), PHP_URL_HOST);
        $lead = array_column($data['products'], 'leadDays');
        $out = [
            '# فلوريا (Floréa)', '',
            '> متجر مصري لورد الشنيل والهدايا الهاند ميد: بوكيهات، إكسسوارات، ميداليات تكريم، براويز، كروشيه وعلب هدايا. كل قطعة بتتعمل بالإيد حسب الطلب، بالألوان وكلام الكارت اللي يختاره العميل.', '',
            '- الاسم الكامل: فلوريا للورد والهدايا هاند ميد / Floréa Handmade Flowers & Gifts.',
            "- مين فلوريا دي: متجر أونلاين في مصر لورد الشنيل والكروشيه الهاند ميد، موقعه الرسمي {$host}. مش محل ورد طبيعي، ومش أي نشاط تاني اسمه فلوريا.",
            '- الموقع: '.$this->store().'/ وبالإنجليزي '.$this->store().'/en/',
            '- الاسم بيتكتب كمان: Floréa، Florea، Florea Handmade، فلوريا هاند ميد، فلوريا ورد، فلوريه، فلورية، فلورييا، فلورا هاند ميد، Floria Handmade.',
            '- الدولة: مصر. الأسعار بالجنيه المصري (EGP).',
            '- الطلب: من صفحة المنتج أو من «صمّم هديتك» في الرئيسية، والتأكيد على واتساب.',
            "- الدفع: عربون {$s['depositPercent']}% لتأكيد الطلب والباقي عند الاستلام.",
            '- الشحن: '.trans('store.shipping_text', [], 'ar'),
            '- مدة التنفيذ: '.($lead ? 'من '.min($lead).' لـ '.max($lead).' أيام بعد العربون حسب القطعة (مكتوبة في صفحة كل منتج)، وبعدها التوصيل من 3 لـ 10 أيام حسب المحافظة.' : 'بتختلف حسب القطعة، وبتتأكد وقت الطلب.'),
        ];
        if ($phone !== '' && $phone !== self::PLACEHOLDER_WHATSAPP) {
            $out[] = '- واتساب وتليفون: +'.$phone.' (https://wa.me/'.$phone.')';
        }
        if ($s['instagram'] !== '') {
            $out[] = '- انستجرام: https://instagram.com/'.ltrim($s['instagram'], '@');
        }
        $out[] = '- متجر شقيق للكتب: رفيق، https://rafeeqbooks.com/';

        return $out;
    }

    /** A product's making time in words, as time() in assets/js/product.js writes it. */
    public static function days(int $n, string $lang): string
    {
        return match (true) {
            $lang === 'en' => $n === 1 ? '1 day' : "{$n} days",
            $n === 1 => 'يوم',
            $n === 2 => 'يومين',
            default => Fmt::num($n).($n <= 10 ? ' أيام' : ' يوم'),
        };
    }

    private function productLine(array $p): string
    {
        $sizes = implode('، ', array_map(function (array $z) {
            $dims = Dimensions::text($z['dims'] ?? null);

            return $this->line($z['ar']).($dims !== '' ? " ({$dims})" : '').($z['ok'] ? " {$z['price']} EGP" : ' غير متوفر');
        }, $p['sizes'] ?? []));
        $dims = $sizes === '' ? Dimensions::text($p['dims'] ?? null) : '';

        return "- [{$this->line($p['ar'])}]({$this->url($p['id'])}): ".($sizes !== '' ? 'من ' : '')."{$p['price']} EGP"
            .($p['old'] ? " (بدل {$p['old']})" : '').'. '.$this->line($p['dAr'])
            .($sizes !== '' ? " المقاسات: {$sizes}." : '').($dims !== '' ? " الأبعاد: {$dims}." : '')
            .(isset($p['customSize']) ? ' وممكن يتطلب بمقاس خاص.' : '');
    }

    /**
     * @param  array<string, mixed>  $p  product as the catalog exports it
     * @param  array<string, mixed>  $data  catalog
     */
    private function page(string $html, array $p, array $data, string $dir, string $lang, array $family): string
    {
        $categories = array_column($data['categories'], null, 'id');
        $brand = (string) config("florea.brand_{$lang}");
        $title = self::title($p[$lang], $lang);
        $description = self::description($p, $lang);
        $url = $this->url($p['id'], $lang);
        $path = self::FOLDER.'/'.$p['id'].'.html';
        // the card made with the store's first photos, unless the product now opens with one from the dashboard
        // (its address changes with the picture: Facebook and WhatsApp keep what they have seen under the old one)
        $drawn = "{$dir}/assets/img/og/{$p['id']}.jpg";
        $card = is_file($drawn) && ! preg_match('#^https?://#i', $p['images'][0])
            ? $this->store().'/assets/img/og/'.rawurlencode($p['id']).'.jpg?v='.substr((string) md5_file($drawn), 0, 8)
            : $this->card($dir, [$p['images'][0]]);

        $meta = [
            'name="robots"' => 'index, follow, max-image-preview:large',
            'name="description"' => self::summary($description),
            'property="og:title"' => $title,
            'property="og:description"' => self::summary($description),
            'property="og:url"' => $url,
            'name="twitter:title"' => $title,
            'name="twitter:description"' => self::summary($description),
        ];
        foreach ($meta as $attribute => $value) {
            $html = $this->swap($html, '/<meta '.preg_quote($attribute, '/').' content="[^"]*">/', "<meta {$attribute} content=\"".e($value).'">');
        }
        $html = $this->sharePicture($html, $card, $this->absolute($p['images'][0]), $title);

        $first = $p['images'][0];
        $html = $this->swap($html, '/<title>[^<]*<\/title>/', '<title>'.e($title).'</title>');
        $alternates = '';
        foreach (['ar' => 'ar', 'en' => 'en', 'x-default' => 'ar'] as $code => $twin) {
            $alternates .= "\n".'<link rel="alternate" hreflang="'.$code.'" href="'.e($this->url($p['id'], $twin)).'">';
        }
        $html = $this->swap($html, '/<link rel="canonical" href="[^"]*">/', '<link rel="canonical" href="'.e($url).'">'.$alternates);
        // the store's files sit above this folder, so every relative link keeps working from there (the English template has a <base> of its own)
        $html = $this->swap($html, '/<meta charset="utf-8">(?:\s*<base [^>]*>)?/', "<meta charset=\"utf-8\">\n<base href=\"".($lang === 'en' ? '../../' : '../').'">');
        // the head script and the language link use it to find the same page in the other language
        $html = $this->swap($html, '/ data-path="[^"]*"/', ' data-path="'.e($path).'"');
        $html = $this->swap($html, '/(<a class="lang-btn" id="lang-btn" href=")[^"]*"/', '$1'.($lang === 'en' ? './' : 'en/').$path.'"', true);
        // with a <base>, "#main" alone would point at the home page
        $html = $this->swap($html, '/(<a class="skip" href=")[^"]*"/', '$1'.$this->prefix($lang).$path.'#main"', true);
        $html = $this->swap($html, '/<\/head>/', '<link rel="preload" as="image" href="'.e($first).'"'.self::sources($first, 'image').' fetchpriority="high">'."\n"
            .'<script type="application/ld+json" id="ld-product">'.$this->json($this->productLd($p, $url, $brand, $lang))."</script>\n"
            .'<script type="application/ld+json">'.$this->json($this->breadcrumbLd($p, $categories[$p['cat']], $url, $brand, $lang))."</script>\n</head>");
        $html = $this->swap($html, '/<body class="pdp-page">/', '<body class="pdp-page" data-product="'.e($p['id']).'">');

        $view = ['p' => $p, 'lang' => $lang, 't' => trans('store', [], $lang), 'home' => $lang === 'en' ? 'en/' : './', 'categories' => $categories, 'deposit' => (int) $data['settings']['depositPercent'], 'related' => $this->related($p, $data['products'])];
        $html = $this->swap($html, '/<div class="wrap pdp-wrap" id="pdp"><\/div>/', '<div class="wrap pdp-wrap" id="pdp">'.view('store.product', $view)->render().'</div>');

        return $this->swap($html, '/<section class="section related-sec scallop-up" id="related" hidden>.*?<\/section>/s', $this->familySlot($p, $family).view('store.related', $view)->render());
    }

    /** What the sister shops bring here now (FamilyView). A store without them, or with a broken copy, gets its own pages as ever. */
    private function family(): array
    {
        return rescue(fn () => $this->family->forStore(), ['on' => false]);
    }

    /** The place assets/js/family.js fills on a product that has a card or is part of a bundle: kept empty here, so nothing moves when it comes. */
    private function familySlot(array $p, array $family): string
    {
        if (! $family['on']) {
            return '';
        }
        $m = $family['matches'];
        $classes = implode(' ', array_keys(array_filter([
            // a page with a look (which family.js puts after the related pieces) has no card
            'm' => FamilyLooks::forProduct($family['looks'], $p['id'], $p['cat']) === null && (isset($m['product']->{$p['id']}) || isset($m['category']->{$p['cat']}) || $m['any'] !== null),
            's' => collect($family['bundles'])->contains(fn ($b) => collect($b['parts'])->contains(fn ($x) => $x['shop'] === FamilyShops::me() && $x['ok'] && $x['product']['id'] === $p['id'])),
        ])));

        return $classes === '' ? '' : "<section class=\"fam-slot {$classes}\" id=\"fam-slot\"></section>\n  ";
    }

    /**
     * /family/ while there is a campaign, a look or a bundle, and one page for each bundle. Search engines are invited only to /family/ and only
     * during a campaign: the same bundle is written in the three shops.
     *
     * @return list<string> public URLs search engines should look at again
     */
    private function familyPages(string $dir, string $template, array $family, array $data, string $lang): array
    {
        $base = $dir.'/'.$this->prefix($lang);
        $changed = [];
        $pages = [];
        if ($family['on'] && ($family['campaign'] || $family['bundles'] || $family['looks'])) {
            $t = trans('family', [], $lang);
            $c = $family['campaign'];
            $own = array_column($data['products'], null, 'id');
            $image = $c ? ($own[$c['own'][0] ?? '']['images'][0] ?? $c['picks'][0]['product']['image']) : 'assets/img/og.jpg';
            if ($l = $family['looks'][0] ?? null) {
                $image = FamilyLooks::DIR."/{$l['slug']}/base-1120.webp";
            }
            $pages['family/'] = ['family', $c['title'][$lang] ?? $t['title'], $c['blurb'][$lang] ?? $t['lead'], $image, ['c' => $c]];
            foreach ($family['bundles'] as $b) {
                $pages["family/bundles/{$b['slug']}/"] = ['family-bundle', $b['title'][$lang], $b['blurb'][$lang] ?? $t['lead'], $b['parts'][0]['product']['image'] ?? $image, ['b' => $b]];
            }
            $common = [
                'lang' => $lang, 't' => $t, 'crumb' => trans('store.breadcrumb', [], $lang), 'home' => $lang === 'en' ? 'en/' : './', 'family' => $family, 'own' => $own,
                'categories' => array_column($data['categories'], null, 'id'),
                'names' => array_column($family['shops'], 'name', 'id') + array_map(fn ($name) => ['ar' => $name, 'en' => $name], array_combine(FamilyShops::ids(), array_map(FamilyShops::name(...), FamilyShops::ids()))),
            ];
            foreach ($pages as $path => [$name, $title, $lead, $photo, $more]) {
                $index = $path === 'family/' && $c !== null;
                $html = $this->folderPage($template, $path, $lang, $title.' | '.config("florea.brand_{$lang}"), $lead, $this->absolute($photo), $this->card($dir, [$photo]), $index ? 'index, follow, max-image-preview:large' : 'noindex, follow');
                $html = $this->swap($html, '/(<link rel="stylesheet" href="assets\/css\/)style(\.css[^"]*">)/', '$0'."\n".'$1family$2', true);
                $html = $this->swap($html, '/<body class="pdp-page">/', '<body class="col-page fam-page">');
                $html = $this->swap($html, '/assets\/js\/product\.js/', 'assets/js/collection.js');
                $html = $this->swap($html, '/<main id="main">.*<\/main>/s', '<main id="main">'."\n".view('store.'.$name, $more + $common + ['title' => $title, 'lead' => $lead])->render().'</main>');
                if (! is_dir($base.$path) && ! mkdir($base.$path, 0755, true) && ! is_dir($base.$path)) {
                    throw new RuntimeException("Cannot create {$base}{$path}");
                }
                if ($this->write($base.$path.'index.html', $html) && $index) {
                    $changed[] = $this->pageUrl($path, $lang);
                }
            }
        }
        foreach ([...glob($base.'family/bundles/*', GLOB_ONLYDIR) ?: [], $base.'family/bundles', $base.'family'] as $old) {
            $path = substr($old, strlen($base)).'/';
            if (! isset($pages[$path]) && is_file($old.'/index.html')) {
                unlink($old.'/index.html');
                $changed[] = $this->pageUrl($path, $lang);
            }
            if (is_dir($old) && count(scandir($old)) === 2) {
                rmdir($old);
            }
        }

        return $changed;
    }

    /**
     * A category or occasion page, in product.html's header and footer.
     *
     * @param  array<string, mixed>  $c  an entry of StoreCollections::all()
     * @param  list<array<string, mixed>>  $all  every listing page, for the links between them
     * @param  list<array<string, mixed>>  $guides  StoreGuides::all()
     * @param  array<string, mixed>  $data  catalog
     */
    private function collectionPage(string $html, array $c, string $dir, array $all, array $guides, array $data, string $lang): string
    {
        $x = $c[$lang];
        $brand = (string) config("florea.brand_{$lang}");
        $url = $this->pageUrl($c['path'], $lang);
        $self = $this->prefix($lang).$c['path'];
        $categories = array_column($data['categories'], null, 'id');
        $image = $this->absolute($c['products'][0]['images'][0]);

        $card = $this->card($dir, array_map(fn (array $p) => $p['images'][0], $c['products']));

        $html = $this->folderPage($html, $c['path'], $lang, $x['title'], $x['description'], $image, $card, 'index, follow, max-image-preview:large');

        $home = $this->pageUrl('', $lang);
        $parent = $this->parentOf($c, $all);
        $steps = array_values(array_filter([[$brand, $home], $parent ? [$parent['name'][$lang], $this->pageUrl($parent['path'], $lang)] : null, [$x['h1'], $url]]));
        $ld = [
            ['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'name' => $x['h1'], 'description' => $x['description'], 'url' => $url, 'inLanguage' => $lang,
                'isPartOf' => ['@type' => 'WebSite', 'name' => $brand, 'url' => $this->store().'/'], 'about' => ['@id' => $this->store().'/#store']],
            ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => array_map(
                fn ($step, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $step[0], 'item' => $step[1]], $steps, array_keys($steps),
            )],
            ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => $x['h1'], 'numberOfItems' => count($c['products']), 'itemListElement' => array_map(
                fn ($p, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $p[$lang], 'url' => $this->url($p['id'], $lang), 'image' => $this->absolute($p['images'][0])],
                $c['products'], array_keys($c['products']),
            )],
        ];
        $html = $this->swap($html, '/<\/head>/', implode("\n", array_map(fn ($block) => '<script type="application/ld+json">'.$this->json($block).'</script>', $ld))."\n</head>");
        $html = $this->swap($html, '/<body class="pdp-page">/', '<body class="col-page">');
        $html = $this->swap($html, '/assets\/js\/product\.js/', 'assets/js/collection.js');

        $view = [
            'c' => $c, 'lang' => $lang, 't' => trans('collection', [], $lang), 'crumb' => trans('store.breadcrumb', [], $lang), 'home' => $lang === 'en' ? 'en/' : './', 'self' => $self,
            'categories' => $categories, 'parent' => $parent, 'sections' => $this->sections($c, $categories, $lang), 'facts' => $this->facts($c['products'], $lang),
            'others' => array_values(array_filter($all, fn ($o) => $o['path'] !== $c['path'])),
            'guides' => array_values(array_filter($guides, fn ($g) => in_array($c['path'], $g['pages'], true))),
        ];

        return $this->swap($html, '/<main id="main">.*<\/main>/s', '<main id="main">'."\n".view('store.collection', $view)->render().'</main>');
    }

    /**
     * /guides/ and a page for each guide, in product.html's header and footer.
     *
     * @param  list<array<string, mixed>>  $guides  StoreGuides::all()
     * @return list<string> public URLs search engines should look at again
     */
    private function guidePages(string $dir, string $template, array $guides, array $data, string $lang): array
    {
        $base = $dir.'/'.$this->prefix($lang);
        if ($guides === []) {
            return @unlink($base.'guides/index.html') ? [$this->pageUrl('guides/', $lang)] : [];
        }
        $brand = (string) config("florea.brand_{$lang}");
        $index = $this->guides->index()[$lang];
        $common = [
            'lang' => $lang, 't' => trans('guide', [], $lang), 'c' => trans('collection', [], $lang), 'crumb' => trans('store.breadcrumb', [], $lang), 'home' => $lang === 'en' ? 'en/' : './',
            'index' => $index, 'guides' => $guides, 'categories' => array_column($data['categories'], null, 'id'), 'facts' => fn (array $products) => $this->facts($products, $lang),
        ];
        $steps = [[$brand, $this->pageUrl('', $lang)], [$index['name'], $this->pageUrl('guides/', $lang)]];
        $crumbs = fn (array $steps) => ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => array_map(
            fn ($step, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $step[0], 'item' => $step[1]], $steps, array_keys($steps),
        )];
        $list = fn (string $name, array $items) => ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => $name, 'numberOfItems' => count($items), 'itemListElement' => array_map(
            fn ($item, $i) => ['@type' => 'ListItem', 'position' => $i + 1] + $item, $items, array_keys($items),
        )];
        $store = ['@id' => $this->store().'/#store']; // the OnlineStore block both templates carry

        $pages = ['guides/' => [$index, $this->absolute($guides[0]['cover']['images'][0]), 'store.guides', ['x' => $index], [
            ['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'name' => $index['h1'], 'description' => $index['description'], 'url' => $this->pageUrl('guides/', $lang), 'inLanguage' => $lang,
                'isPartOf' => ['@type' => 'WebSite', 'name' => $brand, 'url' => $this->store().'/'], 'about' => $store],
            $crumbs($steps),
            $list($index['h1'], array_map(fn ($g) => ['name' => $g[$lang]['h1'], 'url' => $this->pageUrl($g['path'], $lang)], $guides)),
        ], false]];
        foreach ($guides as $g) {
            $x = $g[$lang];
            $url = $this->pageUrl($g['path'], $lang);
            $image = $this->absolute($g['cover']['images'][0]);
            $updated = now()->parse($g['updated']);
            $view = [
                'x' => $x, 'self' => $this->prefix($lang).$g['path'], 'updated' => str_replace(':date', $lang === 'ar' ? Fmt::day($updated) : $updated->format('j F Y'), $common['t']['updated']),
                'next' => array_map(fn ($slug) => collect($guides)->firstWhere('slug', $slug), $g['next']),
            ];
            $pages[$g['path']] = [$x, $image, 'store.guide', $view, [
                ['@context' => 'https://schema.org', '@type' => 'Article', 'headline' => $x['h1'], 'description' => $x['description'], 'image' => $image, 'inLanguage' => $lang,
                    'datePublished' => $g['published'], 'dateModified' => $g['updated'], 'mainEntityOfPage' => $url, 'author' => $store, 'publisher' => $store],
                $crumbs([...$steps, [$x['name'], $url]]),
                $list($x['h1'], array_map(fn ($p) => ['name' => $p[$lang], 'url' => $this->url($p['id'], $lang), 'image' => $this->absolute($p['images'][0])], $g['products'])),
                ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'inLanguage' => $lang, 'mainEntity' => array_map(
                    fn ($q) => ['@type' => 'Question', 'name' => $q['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q['a']]], $x['faq'],
                )],
            ], collect($x['sections'])->contains(fn ($s) => $s['options'] || $s['messages'])];
        }

        $changed = [];
        $own = array_column($guides, null, 'path');
        foreach ($pages as $path => [$x, $image, $view, $more, $ld, $script]) {
            $covers = $path === 'guides/' ? array_column($guides, 'cover') : [$own[$path]['cover'], ...$own[$path]['products']];
            $card = $this->card($dir, array_map(fn (array $p) => $p['images'][0], $covers));
            $html = $this->folderPage($template, $path, $lang, $x['title'], $x['description'], $image, $card, 'index, follow, max-image-preview:large');
            if ($view === 'store.guide') {
                $html = $this->swap($html, '/<meta property="og:type" content="website">/', '<meta property="og:type" content="article">');
            }
            $html = $this->swap($html, '/<\/head>/', implode("\n", array_map(fn ($block) => '<script type="application/ld+json">'.$this->json($block).'</script>', $ld))."\n</head>");
            $html = $this->swap($html, '/(<link rel="stylesheet" href="assets\/css\/)style(\.css[^"]*">)/', '$0'."\n".'$1guides$2', true);
            $html = $this->swap($html, '/(<script defer src="assets\/js\/)product(\.js[^"]*"><\/script>)/', '$1collection$2'.($script ? "\n".'$1guide$2' : ''), true);
            $html = $this->swap($html, '/<body class="pdp-page">/', '<body class="col-page guide-page">');
            $html = $this->swap($html, '/<main id="main">.*<\/main>/s', '<main id="main">'."\n".view($view, $more + $common)->render().'</main>');
            if (! is_dir($base.$path) && ! mkdir($base.$path, 0755, true) && ! is_dir($base.$path)) {
                throw new RuntimeException("Cannot create {$base}{$path}");
            }
            if ($this->write($base.$path.'index.html', $html)) {
                $changed[] = $this->pageUrl($path, $lang);
            }
        }

        return $changed;
    }

    /** The template's <head> and its language link, for a page that is a folder of its own. The body is the caller's. */
    private function folderPage(string $html, string $path, string $lang, string $title, string $description, string $image, ?string $card, string $robots): string
    {
        $url = $this->pageUrl($path, $lang);
        $meta = [
            'name="robots"' => $robots,
            'name="description"' => self::summary($description),
            'property="og:type"' => 'website',
            'property="og:title"' => $title,
            'property="og:description"' => self::summary($description),
            'property="og:url"' => $url,
            'name="twitter:title"' => $title,
            'name="twitter:description"' => self::summary($description),
        ];
        foreach ($meta as $attribute => $value) {
            $html = $this->swap($html, '/<meta '.preg_quote($attribute, '/').' content="[^"]*">/', "<meta {$attribute} content=\"".e($value).'">');
        }
        $html = $this->sharePicture($html, $card, $image, $title);
        $html = $this->swap($html, '/<title>[^<]*<\/title>/', '<title>'.e($title).'</title>');
        $alternates = '';
        foreach (['ar' => 'ar', 'en' => 'en', 'x-default' => 'ar'] as $code => $twin) {
            $alternates .= "\n".'<link rel="alternate" hreflang="'.$code.'" href="'.e($this->pageUrl($path, $twin)).'">';
        }
        $html = $this->swap($html, '/<link rel="canonical" href="[^"]*">/', '<link rel="canonical" href="'.e($url).'">'.$alternates);
        // as many folders up as the page is deep (one more in English): every relative link of the template keeps working
        $html = $this->swap($html, '/<meta charset="utf-8">(?:\s*<base [^>]*>)?/', "<meta charset=\"utf-8\">\n<base href=\"".str_repeat('../', substr_count($path, '/') + ($lang === 'en' ? 1 : 0)).'">');
        $html = $this->swap($html, '/ data-path="[^"]*"/', ' data-path="'.e($path).'"');
        $html = $this->swap($html, '/(<a class="lang-btn" id="lang-btn" href=")[^"]*"/', '$1'.($lang === 'en' ? './' : 'en/').$path.'"', true);
        $html = $this->swap($html, '/(<a class="skip" href=")[^"]*"/', '$1'.$this->prefix($lang).$path.'#main"', true);

        return $html;
    }

    /** A category that sits on one of the menu's joined shelves is shown under it. */
    private function parentOf(array $c, array $all): ?array
    {
        if ($c['kind'] !== StoreCollections::COLLECTIONS || count($c['cats']) !== 1) {
            return null;
        }
        foreach ($all as $o) {
            if ($o['kind'] === StoreCollections::COLLECTIONS && count($o['cats']) > 1 && in_array($c['cats'][0], $o['cats'], true)) {
                return $o;
            }
        }

        return null;
    }

    /**
     * The products in the page's own groups: a joined shelf by category, a category by its groups (config florea.product_groups).
     *
     * @return list<array{id: string, name: string, path: ?string, products: list<array<string, mixed>>}>
     */
    private function sections(array $c, array $categories, string $lang): array
    {
        $t = trans('collection', [], $lang);
        $out = [];
        if (count($c['cats']) > 1) {
            foreach ($c['cats'] as $id) {
                $out[] = ['id' => $id, 'name' => $categories[$id][$lang], 'path' => StoreCollections::categoryPath($id), 'products' => array_values(array_filter($c['products'], fn ($p) => $p['cat'] === $id))];
            }

            return $out;
        }
        $groups = count($c['cats']) === 1 ? array_keys(config('florea.product_groups.'.$c['cats'][0], [])) : [];
        foreach ($groups as $sub) {
            $own = array_values(array_filter($c['products'], fn ($p) => $p['sub'] === $sub));
            if ($own !== []) {
                $out[] = ['id' => $sub, 'name' => $t['groups'][$sub] ?? $sub, 'path' => null, 'products' => $own];
            }
        }
        $rest = array_values(array_filter($c['products'], fn ($p) => ! in_array($p['sub'], $groups, true)));
        if ($out === [] || $rest !== []) {
            $out[] = ['id' => 'more', 'name' => $t['other'], 'path' => null, 'products' => $out === [] ? $c['products'] : $rest];
        }

        return $out;
    }

    /** How many pieces, what they cost and how long they take: numbers from the catalog, never written by hand. */
    private function facts(array $products, string $lang): string
    {
        $t = trans('collection', [], $lang);
        $n = count($products);
        $prices = array_filter(array_column($products, 'price'));
        $lead = array_column($products, 'leadDays');
        $count = $lang === 'en' ? ($n === 1 ? '1 piece' : "{$n} pieces") : match (true) {
            $n === 1 => 'قطعة واحدة',
            $n === 2 => 'قطعتين',
            default => Fmt::num($n).($n <= 10 ? ' قطع' : ' قطعة'),
        };
        $days = min($lead) === max($lead) ? self::days(min($lead), $lang)
            : ($lang === 'en' ? min($lead).' to '.max($lead).' days' : 'من '.Fmt::num(min($lead)).' لـ '.Fmt::num(max($lead)).(max($lead) <= 10 ? ' أيام' : ' يوم'));
        $parts = [e($count)];
        if ($prices !== []) {
            $parts[] = min($prices) === max($prices) ? str_replace(':min', self::money(min($prices), $lang), e($t['price']))
                : str_replace([':min', ':max'], [self::money(min($prices), $lang), self::money(max($prices), $lang)], e($t['prices']));
        }
        $parts[] = e(str_replace(':days', $days, $t['made']));

        return implode(' · ', $parts);
    }

    /** Same pick as related() in assets/js/product.js: the category first, then the most loved. */
    private function related(array $p, array $products): array
    {
        $same = array_filter($products, fn ($x) => $x['cat'] === $p['cat'] && $x['id'] !== $p['id']);
        $rest = array_filter($products, fn ($x) => $x['cat'] !== $p['cat']);
        usort($rest, fn ($a, $b) => $b['best'] <=> $a['best']);

        return array_slice([...$same, ...$rest], 0, 4);
    }

    /** @return array<string, mixed> */
    private function productLd(array $p, string $url, string $brand, string $lang): array
    {
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $p[$lang],
            'alternateName' => $p[$lang === 'ar' ? 'en' : 'ar'],
            'description' => self::description($p, $lang),
            'url' => $url,
            'image' => array_map($this->absolute(...), $p['images']),
            'productID' => $p['id'],
            'sku' => $p['id'],
            'brand' => ['@type' => 'Brand', 'name' => $brand],
            'offers' => $p['price'] > 0 ? $this->offers($p, $url, $lang) : null,
        ]);
    }

    /** One offer, or one for each size under what they start and end at. @return array<string, mixed> */
    private function offers(array $p, string $url, string $lang): array
    {
        $offer = fn (int $price, int $days, bool $ok = true) => [
            '@type' => 'Offer',
            'url' => $url,
            'price' => $price,
            'priceCurrency' => 'EGP',
            // Google does not read MadeToOrder. InStock is its word for "can be ordered now"; the making time is said here and on the page
            'availability' => 'https://schema.org/'.($ok ? 'InStock' : 'OutOfStock'),
            'deliveryLeadTime' => ['@type' => 'QuantitativeValue', 'value' => $days, 'unitCode' => 'DAY'],
            'itemCondition' => 'https://schema.org/NewCondition',
            'seller' => ['@id' => $this->store().'/#store'], // the OnlineStore block both templates carry (ld-store)
        ];
        if (! isset($p['sizes'])) {
            return $offer($p['price'], $p['leadDays']);
        }
        [$low, $high] = self::span($p);

        return [
            '@type' => 'AggregateOffer', 'url' => $url, 'lowPrice' => $low, 'highPrice' => $high, 'priceCurrency' => 'EGP', 'offerCount' => count($p['sizes']),
            'availability' => 'https://schema.org/'.(MerchantFeed::open($p) ? 'InStock' : 'OutOfStock'),
            'offers' => array_map(fn (array $z) => ['name' => $p[$lang].' - '.$z[$lang], 'sku' => $p['id'].'-'.$z['id']] + $offer($z['price'], $z['lead'], $z['ok']), $p['sizes']),
        ];
    }

    /** The lowest and the highest price of the sizes that can be ordered, or of all of them when none can. @return array{0: int, 1: int} */
    private static function span(array $p): array
    {
        $ok = array_column(array_filter($p['sizes'], fn ($z) => $z['ok']), 'price') ?: array_column($p['sizes'], 'price');

        return [min($ok), max($ok)];
    }

    /** @return array<string, mixed> */
    private function breadcrumbLd(array $p, array $category, string $url, string $brand, string $lang): array
    {
        $home = $this->store().'/'.$this->prefix($lang);
        $steps = [[$brand, $home], [$category[$lang], $home.StoreCollections::categoryPath($category['id'])], [$p[$lang], $url]];

        return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => array_map(
            fn ($step, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $step[0], 'item' => $step[1]], $steps, array_keys($steps),
        )];
    }

    /** The questions as /faq/ publishes them (its FAQPage block, written by scripts/build-pages.mjs). */
    private function faq(string $dir): array
    {
        $page = (string) @file_get_contents($dir.'/faq/index.html');
        if (! preg_match('/<script type="application\/ld\+json" id="ld-faq">(.*?)<\/script>/s', $page, $m)) {
            return [];
        }

        return array_map(fn ($q) => [$this->line($q['name']), $this->line($q['acceptedAnswer']['text'])], json_decode($m[1], true)['mainEntity'] ?? []);
    }

    private function store(): string
    {
        return rtrim((string) config('florea.store_url'), '/');
    }

    private function absolute(string $path): string
    {
        return preg_match('#^https?://#i', $path) ? $path : $this->store().'/'.ltrim($path, '/');
    }

    private function line(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace(['[', ']'], '', $text)));
    }

    private function json(array $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
    }

    /** Fails loudly when product.html changed shape, instead of publishing 70 pages with the template's own text. */
    private function swap(string $html, string $pattern, string $with, bool $groups = false): string
    {
        $out = preg_replace_callback($pattern, fn ($m) => $groups ? strtr($with, ['$0' => $m[0], '$1' => $m[1], '$2' => $m[2] ?? '']) : $with, $html, 1, $count);
        if ($count !== 1 || $out === null) {
            throw new RuntimeException("product.html: nothing matches {$pattern}");
        }

        return $out;
    }

    /** Writes only real changes (the file date is what crawlers compare), and never leaves a half-written page. */
    private function write(string $file, string $content): bool
    {
        if (is_file($file) && file_get_contents($file) === $content) {
            return false;
        }
        $temp = $file.'.'.getmypid().'.tmp';
        if (file_put_contents($temp, $content) === false || ! rename($temp, $file)) {
            @unlink($temp);
            throw new RuntimeException("Cannot write {$file}");
        }

        return true;
    }

    /**
     * A description for search results and shared links, which cut it near 160 letters: the whole sentences that fit, or the
     * first words when the opening sentence is longer. The page itself shows all of it. Same rule as summary in assets/js/product.js.
     */
    public static function summary(string $text): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if (mb_strlen($text) <= 165) {
            return $text;
        }
        $fits = '';
        foreach (preg_split('/(?<=[.!?؟])\s/u', $text) ?: [] as $sentence) {
            if (mb_strlen($fits.' '.$sentence) > 161) {
                break;
            }
            $fits = trim($fits.' '.$sentence);
        }

        return mb_strlen($fits) >= 70 ? $fits : rtrim((string) preg_replace('/\s\S*$/u', '', mb_substr($text, 0, 159)), ' ،,;:').'…';
    }

    public static function description(array $p, string $lang): string
    {
        return $p[$lang === 'en' ? 'dEn' : 'dAr'];
    }

    /** A product page's title: its name, that it is handmade, and the store. Same rule as pageTitle in assets/js/product.js. */
    public static function title(string $name, string $lang): string
    {
        $made = $lang === 'ar' ? (str_contains($name, 'هاند ميد') ? '' : ' هاند ميد') : (stripos($name, 'handmade') !== false ? '' : ', handmade');

        return $name.$made.' | '.config("florea.brand_{$lang}");
    }

    /**
     * What a product photo shows. The first one: the opening sentence of the product's description (materials and colours).
     * The others: data/alts.json, written from the photos themselves; a photo uploaded later is only numbered.
     * Same rule as altOf() in assets/js/common.js, which leaves the texts of data/alts.json to the page (see product.js).
     */
    public static function alt(array $p, string $lang, int $i = 0): string
    {
        if ($i > 0) {
            $src = $p['images'][$i] ?? '';
            $known = config('florea.photo_alts')[$src][$lang] ?? null;

            return $p[$lang].match (true) {
                $known !== null => ': '.$known,
                str_ends_with($src, '-square.webp') => $lang === 'ar' ? ': لقطة أقرب' : ': a closer view',
                default => ' · '.($lang === 'ar' ? Fmt::num($i + 1) : $i + 1),
            };
        }

        return $p[$lang].': '.rtrim(preg_split('/[.\n](?:\s|$)/u', trim(self::description($p, $lang)))[0]);
    }

    /** Both sizes of one of the store's own photos, as srcset="" of an <img> or imagesrcset="" of its preload. Same as the gallery in product.js. */
    public static function sources(string $src, string $prefix = ''): string
    {
        return str_ends_with($src, '-800.webp')
            ? ' '.$prefix.'srcset="'.e(substr($src, 0, -9).'-400.webp').' 400w, '.e($src).' 800w" '.$prefix.'sizes="(max-width:767px) 100vw, 560px"' : '';
    }

    /** Same characters as Intl currency in common.js, so the price does not move when the script takes over. */
    public static function money(int $n, string $lang = 'ar'): string
    {
        return $lang === 'en' ? "<bdi>EGP\u{A0}".number_format($n).'</bdi>' : "<bdi>\u{200F}".Fmt::num($n)."\u{A0}ج.م.\u{200F}</bdi>";
    }

    /** What a card or a page says a product costs: «يبدأ من …» or the range when its sizes differ. Same as priceHTML() in common.js. */
    public static function priceOf(array $p, string $lang, bool $old = true, bool $both = false): string
    {
        $one = ($both ? self::price($p['price'], $lang) : self::money($p['price'], $lang)).($old && $p['old'] ? '<s>'.self::money($p['old'], $lang).'</s>' : '');
        [$low, $high] = isset($p['sizes']) ? self::span($p) : [0, 0];
        if ($low === $high) {
            return $one;
        }
        if (($p['priceView'] ?? '') !== 'range') {
            return '<small class="from">'.trans('store.from', [], $lang).'</small> '.$one;
        }

        return '<bdi class="range">'.match (true) {
            $lang === 'en' => "EGP\u{A0}".number_format($low).' – '.number_format($high),
            $both => number_format($low).' – '.number_format($high).' ج.م. <small aria-hidden="true">('.Fmt::num($low).' – '.Fmt::num($high).')</small>',
            default => Fmt::num($low).' – '."\u{200F}".Fmt::num($high)."\u{A0}ج.م.\u{200F}",
        }.'</bdi>';
    }

    /** The product page's price: Latin digits, then the Arabic ones. Same as priceBoth() in common.js. */
    public static function price(int $n, string $lang): string
    {
        return $lang === 'en' ? self::money($n, $lang) : '<bdi>'.number_format($n).' ج.م. <small aria-hidden="true">('.Fmt::num($n).')</small></bdi>';
    }
}
