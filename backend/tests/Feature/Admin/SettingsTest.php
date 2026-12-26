<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Setting;
use App\Models\User;
use App\Services\CatalogExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('florea:import-catalog');
        $this->actingAs(User::factory()->create());
    }

    private function settings(array $over = []): array
    {
        return array_merge([
            'whatsapp' => '201000000000', 'instagram' => '@florea.eg', 'deposit_percent' => 50,
            'governorates' => "القاهرة\nالجيزة\n", 'promo_ar' => 'شحن مجاني', 'promo_en' => 'Free shipping',
        ], $over);
    }

    public function test_settings_save_and_show_in_catalog(): void
    {
        $this->put('/admin/settings', $this->settings())->assertRedirect('/admin/settings');

        $s = $this->getJson('/api/catalog')->json('settings');
        $this->assertSame('florea.eg', $s['instagram']);
        $this->assertSame(['القاهرة', 'الجيزة'], $s['governorates']);
        $this->assertSame(50, $s['depositPercent']);
        $this->assertSame('201000000000', $s['whatsapp']);
        $this->assertSame('شحن مجاني', $s['promo']['ar']);
    }

    public function test_settings_page_shows_values_one_governorate_per_line(): void
    {
        $this->put('/admin/settings', $this->settings());
        $html = $this->get('/admin/settings')->assertOk()->getContent();
        $this->assertStringContainsString("القاهرة\nالجيزة", $html);
        $this->assertStringContainsString('value="florea.eg"', $html);
    }

    public function test_the_moving_bar_has_a_switch_and_the_owner_says_whether_it_can_be_closed(): void
    {
        $promo = fn () => $this->getJson('/api/catalog')->json('settings.promo');
        $this->assertSame(['ar', 'en'], array_keys($promo())); // as it was: shown, no close button

        $this->putJson('/admin/settings', $this->settings(['promo_form' => '1', 'promo_closable' => '1']))->assertOk();
        $this->assertSame([false, true], [$promo()['on'], $promo()['closable']]);
        $this->assertSame('شحن مجاني', $promo()['ar']); // the text waits for the switch
        $this->putJson('/admin/settings', $this->settings())->assertOk(); // a form without the switches leaves them
        $this->assertFalse($promo()['on']);
        $html = $this->get('/admin/settings')->assertOk()->assertSee('الشريط المتحرك')->getContent();
        $this->assertDoesNotMatchRegularExpression('/name="promo_on" value="1"\s+checked/', $html);
        $this->assertMatchesRegularExpression('/name="promo_closable" value="1"\s+checked/', $html);

        $this->putJson('/admin/settings', $this->settings(['promo_form' => '1', 'promo_on' => '1']))->assertOk();
        $this->assertSame(['شحن مجاني', false, false], [$promo()['ar'], isset($promo()['closable']), isset($promo()['on'])]);
    }

    public function test_empty_instagram_is_allowed(): void
    {
        $this->putJson('/admin/settings', $this->settings(['instagram' => '']))->assertOk();
        $this->assertSame('', $this->getJson('/api/catalog')->json('settings.instagram'));
    }

    public function test_settings_validation(): void
    {
        $this->putJson('/admin/settings', $this->settings(['whatsapp' => '+20 100']))->assertJsonValidationErrors('whatsapp');
        $this->putJson('/admin/settings', $this->settings(['whatsapp' => '12345']))->assertJsonValidationErrors('whatsapp');
        $this->putJson('/admin/settings', $this->settings(['deposit_percent' => 101]))->assertJsonValidationErrors('deposit_percent');
        $this->putJson('/admin/settings', $this->settings(['deposit_percent' => -1]))->assertJsonValidationErrors('deposit_percent');
        $this->putJson('/admin/settings', $this->settings(['governorates' => "\n \n"]))->assertJsonValidationErrors('governorates');
        $this->putJson('/admin/settings', $this->settings(['governorates' => "القاهرة\n القاهرة \nالجيزة"]))->assertJsonValidationErrors('governorates');
        $this->putJson('/admin/settings', $this->settings(['instagram' => 'bad handle!']))->assertJsonValidationErrors('instagram');
        $this->putJson('/admin/settings', $this->settings(['promo_ar' => str_repeat('ا', 201)]))->assertJsonValidationErrors('promo_ar');
        $this->putJson('/admin/settings', $this->settings(['promo_en' => str_repeat('a', 201)]))->assertJsonValidationErrors('promo_en');
    }

    public function test_governorates_are_trimmed_and_blank_lines_dropped(): void
    {
        $this->putJson('/admin/settings', $this->settings(['governorates' => "  القاهرة \r\n\r\n الجيزة\r\n"]))->assertOk();
        $this->assertSame(['القاهرة', 'الجيزة'], Setting::current()->governorates);
    }

    public function test_theme_accepts_only_contract_values(): void
    {
        $this->put('/admin/theme', ['mood' => 'nope', 'season' => 'none', 'scheme' => 'auto'])->assertSessionHasErrors('mood');
        $this->put('/admin/theme', ['mood' => 'night', 'season' => 'xmas', 'scheme' => 'auto'])->assertSessionHasErrors('season');
        $this->put('/admin/theme', ['mood' => 'night', 'season' => 'none', 'scheme' => 'blue'])->assertSessionHasErrors('scheme');

        $this->put('/admin/theme', ['mood' => 'night', 'season' => 'none', 'scheme' => 'auto', 'hero' => 'loud'])->assertSessionHasErrors('hero');

        $this->put('/admin/theme', ['mood' => 'night', 'season' => 'ramadan', 'scheme' => 'dark', 'hero' => 'bloom'])->assertRedirect('/admin/theme');
        $this->assertSame(['mood' => 'night', 'season' => 'ramadan', 'scheme' => 'dark', 'hero' => 'bloom'], $this->getJson('/api/catalog')->json('settings.theme'));
    }

    public function test_theme_page_lists_every_option_and_opens_store_preview_in_new_tab(): void
    {
        config(['florea.store_url' => 'https://store.example.test']);
        $html = $this->get('/admin/theme')->assertOk()->getContent();

        foreach (config('florea.theme.options') as $key => $values) {
            foreach ($values as $v) {
                $this->assertStringContainsString('name="'.$key.'" value="'.$v.'"', $html);
            }
        }
        $this->assertStringContainsString('href="https://store.example.test/?mood=romantic&amp;season=none&amp;scheme=auto&amp;hero=calm"', $html);
        $this->assertStringContainsString('target="_blank"', $html);
        $this->assertStringContainsString('rel="noopener"', $html);
        $this->assertStringNotContainsString('<iframe', $html);
    }

    public function test_theme_default_matches_repo_catalog_when_present(): void
    {
        $repo = json_decode((string) file_get_contents(base_path('../data/catalog.json')), true);
        $theme = $repo['settings']['theme'] ?? null;
        if ($theme === null) {
            $this->markTestSkipped('repo catalog has no theme yet');
        }
        $this->assertSame($theme, config('florea.theme.default'));
    }

    public function test_category_hide_hides_its_products_in_catalog(): void
    {
        $cat = Category::orderBy('sort')->first();
        $before = collect($this->getJson('/api/catalog')->json('products'))->where('cat', $cat->id)->count();
        $this->assertGreaterThan(0, $before);

        $this->putJson('/admin/categories/'.$cat->id, ['name_ar' => $cat->name_ar, 'name_en' => $cat->name_en, 'sort' => $cat->sort, 'icon' => $cat->icon, 'visible' => 0])->assertOk();

        $json = $this->getJson('/api/catalog');
        $this->assertCount(0, collect($json->json('products'))->where('cat', $cat->id));
        $this->assertNotContains($cat->id, collect($json->json('categories'))->pluck('id')->all());
    }

    public function test_category_create_validates_slug_unique_and_icon(): void
    {
        $ok = ['id' => 'new-cat', 'name_ar' => 'فئة جديدة', 'name_en' => 'New', 'sort' => 5, 'icon' => 'gift-tag', 'visible' => 1];
        $this->postJson('/admin/categories', array_merge($ok, ['id' => 'Bad Id']))->assertJsonValidationErrors('id');
        $this->postJson('/admin/categories', array_merge($ok, ['id' => Category::first()->id]))->assertJsonValidationErrors('id');
        $this->postJson('/admin/categories', array_merge($ok, ['icon' => 'skull']))->assertJsonValidationErrors('icon');
        $this->postJson('/admin/categories', array_merge($ok, ['name_ar' => '']))->assertJsonValidationErrors('name_ar');

        $this->postJson('/admin/categories', $ok)->assertOk();
        $this->assertTrue((bool) Category::find('new-cat')->visible);
        $this->assertSame('gift-tag', Category::find('new-cat')->icon);
    }

    public function test_category_update_cannot_change_id(): void
    {
        $cat = Category::first();
        $this->putJson('/admin/categories/'.$cat->id, ['id' => 'hacked', 'name_ar' => 'اسم', 'name_en' => 'Name', 'sort' => 3, 'icon' => 'gift-tag', 'visible' => 1])->assertOk();
        $this->assertNull(Category::find('hacked'));
        $this->assertSame('اسم', $cat->fresh()->name_ar);
    }

    public function test_categories_page_lists_all_including_hidden(): void
    {
        Category::first()->update(['visible' => false]);
        $this->get('/admin/categories')->assertOk()->assertSee('مخفية')->assertSee(Category::first()->name_ar);
    }

    public function test_backup_download_equals_exporter(): void
    {
        $res = $this->get('/admin/catalog-backup');
        $res->assertDownload('catalog.json');
        $this->assertSame(app(CatalogExporter::class)->toJson(), $res->streamedContent());
    }

    public function test_backup_matches_store_shape_even_with_uploaded_image(): void
    {
        $p = \App\Models\Product::first();
        $p->update(['images' => array_merge($p->images, ['https://florea-admin.example.test/storage/products/'.$p->id.'/aaaaaaaaaaaaaaaaaaaa-800.webp'])]);

        $c = json_decode($this->get('/admin/catalog-backup')->streamedContent(), true);
        $this->assertSame(['settings', 'categories', 'products', 'occasions'], array_keys($c));
        $catIds = array_column($c['categories'], 'id');
        foreach ($c['products'] as $row) {
            $this->assertContains($row['cat'], $catIds);
            $this->assertIsInt($row['leadDays']);
            $this->assertNotSame('', trim($row['dAr']).trim($row['dEn']));
            $this->assertNotEmpty($row['images']);
        }
    }

    public function test_category_ids_must_be_kebab_case(): void
    {
        $ok = ['name_ar' => 'فئة', 'name_en' => 'Cat', 'sort' => 1, 'icon' => 'gift-tag', 'visible' => 1];
        foreach (['a--b', '-x', 'x-'] as $bad) {
            $this->postJson('/admin/categories', $ok + ['id' => $bad])->assertJsonValidationErrors('id');
        }
        $this->postJson('/admin/categories', $ok + ['id' => 'fresh-cat-2'])->assertOk();
    }
}
