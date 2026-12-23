<?php

namespace App\Services;

use App\Support\Fmt;

/**
 * The store's guides (/guides/ and /guides/{slug}/): texts from data/guides/*.json (its index.json says how a file is
 * written), products, prices and making times from the dashboard's catalog. Nothing live is typed in the texts:
 * a product that left the shop leaves its guides, a section that asked for products and got none is not shown, and a
 * sentence whose live value is missing is left out. A guide without any product is not written.
 * StorePages writes the pages; scripts/build-pages.mjs links to them (guidePages()).
 */
class StoreGuides
{
    public const GUIDES = 'guides';

    /** A price per piece with a minimum quantity («السعر للقطعة، وأقل عدد 20») is not what one gift costs. */
    private const BY_COUNT = 'أقل عدد';

    /** @var array<string, mixed> catalog */
    private array $data = [];

    /** @var array<string, array<string, mixed>> category and occasion pages by path */
    private array $pages = [];

    /** @var array<string, array<string, mixed>> guide files by slug */
    private array $files = [];

    private string $lang = 'ar';

    /** @var list<array<string, mixed>> products the cards of this guide show, in their order */
    private array $shown = [];

    /** @return array<string, mixed> the texts of /guides/ itself */
    public function index(): array
    {
        return $this->read('index');
    }

    /**
     * @param  array<string, mixed>  $data  catalog as CatalogExporter gives it
     * @param  list<array<string, mixed>>  $listings  StoreCollections::all(): the only pages a guide may link to
     * @return list<array{slug: string, path: string, published: string, updated: string, cover: ?array<string, mixed>, pages: list<string>, next: list<string>, products: list<array<string, mixed>>, ar: array<string, mixed>, en: array<string, mixed>}>
     */
    public function all(array $data, array $listings): array
    {
        $this->data = $data;
        $this->pages = array_column($listings, null, 'path');
        $this->files = [];
        foreach ($this->index()['order'] ?? [] as $slug) {
            $this->files[$slug] = $this->read($slug);
        }

        $out = [];
        foreach ($this->files as $slug => $file) {
            $guide = ['slug' => $slug, 'path' => self::path($slug), 'published' => $file['published'], 'updated' => $file['updated'], 'pages' => $file['pages'], 'next' => $file['next']];
            foreach (['en', 'ar'] as $lang) { // Arabic last: its cards are the guide's products (the same in both)
                $this->lang = $lang;
                $this->shown = [];
                $guide[$lang] = $this->texts($file);
            }
            $guide['products'] = array_values(array_column($this->shown, null, 'id'));
            $guide['cover'] = $this->pick(['ids' => $file['cover'], 'max' => 1])[0] ?? $guide['products'][0] ?? null;
            if ($guide['products'] !== []) {
                $out[] = $guide;
            }
        }
        // a guide suggests only guides that are written
        $written = array_column($out, 'slug');

        return array_map(fn ($g) => ['next' => array_values(array_intersect($g['next'], $written))] + $g, $out);
    }

    public static function path(string $slug): string
    {
        return self::GUIDES.'/'.$slug.'/';
    }

    /** @return array<string, mixed> */
    private function read(string $name): array
    {
        $file = config('florea.guides_dir').'/'.$name.'.json';

        return is_file($file) ? json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR) : [];
    }

    /** @return array<string, mixed> one language of a guide, live values in place */
    private function texts(array $file): array
    {
        $x = $file[$this->lang];
        $sections = [];
        foreach ($file['sections'] as $s) {
            array_push($sections, ...(isset($s['brackets']) ? $this->brackets($s) : [$this->section($s)]));
        }

        return [
            'name' => $x['name'],
            'title' => $this->fill($x['title'], $file),
            'description' => $this->fill($x['description'], $file),
            'h1' => $this->fill($x['h1'], $file),
            'answer' => $this->fill($x['answer'], $file),
            'sections' => array_values(array_filter($sections)),
            // plain text: the page and its FAQPage data say the same words
            'faq' => array_values(array_filter(array_map(fn ($q) => ($a = $this->fill($q['a'], $file)) === null ? null : ['q' => $q['q'], 'a' => $a], $x['faq']))),
        ];
    }

    /** @return array<string, mixed>|null null when it asked the catalog for something and there is nothing */
    private function section(array $s): ?array
    {
        $x = $s[$this->lang];
        $products = isset($s['pick']) ? $this->pick($s['pick']) : [];
        $this->show($products);
        $live = [
            'products' => $products,
            'cats' => $this->cats($s['cats'] ?? []),
            'days' => isset($s['days']) ? $this->pick($s['days'] + ['max' => 20]) : [],
            'options' => $this->options($s['options'] ?? []),
            'items' => $this->items($s['items'] ?? []),
        ];
        $asks = array_intersect(['pick', 'cats', 'days', 'options', 'items'], array_keys($s)) !== [];
        if ($asks && array_filter($live) === []) {
            return null;
        }

        return $live + [
            'id' => $s['id'],
            'tab' => $x['tab'] ?? null,
            'h2' => $x['h2'],
            'text' => $this->lines($x['text'] ?? []),
            'list' => $this->lines($x['list'] ?? []),
            'table' => isset($x['table']) ? ['head' => $x['table']['head'], 'rows' => array_values(array_filter(array_map($this->row(...), $x['table']['rows'])))] : null,
            'messages' => array_map(fn ($m) => ['html' => $this->message($m['text']), 'to' => $m['to'] ?? null], $x['messages'] ?? []),
            'links' => $this->links($s['links'] ?? []),
        ];
    }

    /** A row of a typed table. A cell whose live value is missing leaves its row out: half a comparison is none. */
    private function row(array $cells): ?array
    {
        $out = array_map(fn ($cell) => $this->fill($cell), $cells);

        return in_array(null, $out, true) ? null : $out;
    }

    /**
     * One section per price bracket that has pieces: [0, 150), [150, 300) … with pieces from as many categories as there are.
     *
     * @return list<array<string, mixed>>
     */
    private function brackets(array $s): array
    {
        $out = [];
        $min = 0;
        foreach ($s['brackets'] as $b) {
            $own = $this->between($min, $b['max']);
            $min = $b['max'];
            if ($own === []) {
                continue;
            }
            $byCat = []; // the lowest price first, in each category and between them
            foreach (collect($own)->sortBy('price') as $p) {
                $byCat[$p['cat']][] = $p;
            }
            $mixed = [];
            for ($i = 0; count($mixed) < count($own); $i++) {
                foreach ($byCat as $list) {
                    isset($list[$i]) ? $mixed[] = $list[$i] : null;
                }
            }
            $mixed = array_slice($mixed, 0, 8);
            $this->show($mixed);
            $h2 = strtr($s[$this->lang]['h2'], ['{max}' => (string) $b['max']]);
            $out[] = [
                'id' => "{$s['id']}-{$b['max']}", 'tab' => null, 'h2' => $h2, 'text' => [$this->rich($b[$this->lang])], 'facts' => $own,
                'products' => $mixed, 'links' => $this->links(array_map(StoreCollections::categoryPath(...), array_slice(array_keys($byCat), 0, 4))),
            ] + ['cats' => [], 'days' => [], 'options' => [], 'items' => [], 'list' => [], 'table' => null, 'messages' => []];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> pieces ordered one at a time, from $min up to but not including $max */
    private function between(int $min, int $max): array
    {
        return array_values(array_filter($this->single($this->data['products']), fn ($p) => $p['price'] >= $min && $p['price'] < $max));
    }

    /** @return list<array<string, mixed>> the products whose price is the price of one gift */
    private function single(array $products): array
    {
        return array_values(array_filter($products, fn ($p) => $p['price'] > 0 && ! StoreCollections::says($p, [self::BY_COUNT])));
    }

    /**
     * Products by name first (in the order written), then those whose own Arabic text says one of the phrases, or whose name does.
     *
     * @param  array{ids?: list<string>, says?: list<string>, match?: list<string>, max?: int}  $rule
     * @return list<array<string, mixed>>
     */
    private function pick(array $rule): array
    {
        $all = array_column($this->data['products'], null, 'id');
        $out = [];
        foreach ($rule['ids'] ?? [] as $id) {
            isset($all[$id]) ? $out[$id] = $all[$id] : null;
        }
        foreach ($all as $id => $p) {
            if ((isset($rule['says']) && StoreCollections::says($p, $rule['says'])) || (isset($rule['match']) && StoreCollections::says(['ar' => $p['ar'], 'dAr' => ''], $rule['match']))) {
                $out[$id] ??= $p;
            }
        }

        return array_slice(array_values($out), 0, $rule['max'] ?? 4);
    }

    private function show(array $products): void
    {
        array_push($this->shown, ...$products);
    }

    /** Rows of a table of categories: their page, who they suit, where the price starts and how long a piece takes. */
    private function cats(array $rows): array
    {
        $out = [];
        $names = array_column($this->data['categories'], $this->lang, 'id');
        foreach ($rows as $r) {
            $own = array_filter($this->inside($r['id']), fn ($p) => ! isset($r['says']) || StoreCollections::says($p, $r['says']));
            $priced = $this->single($own);
            if ($own === [] || $priced === [] || ! isset($names[$r['id']])) {
                continue;
            }
            $out[] = ['name' => $names[$r['id']], 'path' => StoreCollections::categoryPath($r['id']), 'for' => $r[$this->lang], 'from' => min(array_column($priced, 'price')), 'days' => $this->lead($own, true)];
        }

        return $out;
    }

    /** «عايز تقول إيه؟»: a word, the flowers that say it (only those the page explains) and pieces made with them. */
    private function options(array $options): array
    {
        $out = [];
        foreach ($options as $o) {
            $products = $this->pick($o['pick']);
            if ($products === []) {
                continue;
            }
            $this->show($products);
            $x = $o[$this->lang];
            $out[] = ['id' => $o['id'], 'tab' => $x['tab'], 'h3' => $x['h3'], 'text' => $this->rich($x['text']), 'flowers' => $this->named($o['flowers']), 'products' => $products, 'links' => $this->links($o['links'])];
        }

        return $out;
    }

    /** @param list<string> $ids @return list<array{id: string, name: string}> the flowers and colours that have pieces now */
    private function named(array $ids): array
    {
        $known = [];
        foreach ($this->files as $file) {
            foreach ($file['sections'] as $s) {
                foreach ($s['items'] ?? [] as $item) {
                    $this->pieces($item) !== [] ? $known[$item['id']] = $item[$this->lang]['name'] : null;
                }
            }
        }

        return array_values(array_map(fn ($id) => ['id' => $id, 'name' => $known[$id]], array_filter($ids, fn ($id) => isset($known[$id]))));
    }

    /** Flowers and colours: name, meaning, swatch, and the real pieces that use it. */
    private function items(array $items): array
    {
        $out = [];
        foreach ($items as $item) {
            if (($pieces = $this->pieces($item)) !== []) {
                $out[] = ['id' => $item['id'], 'colors' => $item['colors'], 'pieces' => $pieces] + $item[$this->lang];
            }
        }

        return $out;
    }

    private function pieces(array $item): array
    {
        return $this->pick(['ids' => $item['ids'], 'max' => 3] + (isset($item['match']) ? ['match' => $item['match']] : []));
    }

    /** @param list<string> $paths @return list<array{path: string, name: string}> links to pages that are there */
    private function links(array $paths): array
    {
        $out = [];
        foreach ($paths as $path) {
            if ($name = $this->pages[$path]['name'][$this->lang] ?? $this->files[$this->slugOf($path)][$this->lang]['name'] ?? null) {
                $out[] = ['path' => $path, 'name' => $name];
            }
        }

        return $out;
    }

    private function slugOf(string $path): string
    {
        return preg_match('#^'.self::GUIDES.'/([a-z0-9-]+)/$#', $path, $m) ? $m[1] : '';
    }

    /** @param list<string> $lines @return list<string> html */
    private function lines(array $lines): array
    {
        return array_values(array_filter(array_map($this->rich(...), $lines), fn ($line) => $line !== null));
    }

    /** A text of the file as html: live values, **strong** and [links](path). A link to a page that is not there is only its words. */
    private function rich(string $text): ?string
    {
        if (($text = $this->fill($text)) === null) {
            return null;
        }
        $html = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', e($text));

        return preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/u', function ($m) {
            [$path] = explode('#', $m[2]);
            $there = $path === '' || in_array($path, ['faq/', 'how-to-order/', 'about/', 'privacy/'], true) || isset($this->pages[$path]) || isset($this->files[$this->slugOf($path)]);

            return $there ? '<a href="'.($this->lang === 'en' ? 'en/' : './').$m[2].'">'.$m[1].'</a>' : $m[1];
        }, $html);
    }

    /** A card message: the place of the name is marked, so assets/js/guide.js can write it in. */
    private function message(string $text): string
    {
        return str_replace('{name}', '<span class="gd-name">'.($this->lang === 'ar' ? '[الاسم]' : '[name]').'</span>', e($text));
    }

    /** Puts the live values in a text; null when one of them is not there now. */
    private function fill(string $text, ?array $file = null): ?string
    {
        $missing = false;
        $out = preg_replace_callback('/\{([a-z]+)(?::([a-z-]+))?\}/', function ($m) use ($file, &$missing) {
            $value = $this->value($m[1], $m[2] ?? null, $file);
            $missing = $missing || $value === null;

            return (string) $value;
        }, $text);

        return $missing ? null : $out;
    }

    private function value(string $key, ?string $of, ?array $file): ?string
    {
        $ar = $this->lang === 'ar';
        $products = $of === null ? $this->data['products'] : $this->inside($of);

        return match ($key) {
            'deposit' => ($ar ? Fmt::num((int) $this->data['settings']['depositPercent']).'٪' : $this->data['settings']['depositPercent'].'%'),
            'shipping' => trans('store.shipping_text', [], $this->lang),
            'delivery' => trans('guide.delivery', ['days' => trans('guide.delivery_days', [], $this->lang)], $this->lang),
            'lead' => $products === [] ? null : $this->lead($products),
            'from' => ($prices = array_column($this->single($products), 'price')) === [] ? null : ($ar ? Fmt::num(min($prices)).' جنيه' : 'EGP '.number_format(min($prices))),
            'brackets' => $this->bracketNames($file ?? []),
            default => null,
        };
    }

    /** "150 و300 و500": the brackets that have pieces now. */
    private function bracketNames(array $file): ?string
    {
        $names = [];
        $min = 0;
        foreach (collect($file['sections'] ?? [])->pluck('brackets')->filter()->first() ?? [] as $b) {
            $this->between($min, $b['max']) !== [] ? $names[] = (string) $b['max'] : null;
            $min = $b['max'];
        }
        if ($this->lang === 'ar') {
            return $names === [] ? null : implode(' و', $names);
        }
        $last = array_pop($names);

        return $names === [] ? $last : implode(', ', $names).' and '.$last;
    }

    /** "من ٢ لـ ١٠ أيام": the making times of these products. $short: without «من», for a table cell. */
    private function lead(array $products, bool $short = false): string
    {
        $days = array_column($products, 'leadDays');
        [$min, $max] = [min($days), max($days)];
        if ($min === $max) {
            return StorePages::days($min, $this->lang);
        }
        if ($this->lang === 'en') {
            return "{$min} to {$max} days";
        }

        return ($short ? '' : 'من ').Fmt::num($min).' لـ '.Fmt::num($max).($max <= 10 ? ' أيام' : ' يوم');
    }

    /** @return list<array<string, mixed>> products of a category, or of a shelf that joins several (data/collections.json) */
    private function inside(string $id): array
    {
        $cats = config("florea.collections.families.{$id}.cats") ?? [$id];

        return array_values(array_filter($this->data['products'], fn ($p) => in_array($p['cat'], $cats, true)));
    }
}
