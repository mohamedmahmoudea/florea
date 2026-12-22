<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\CatalogExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('florea:import-catalog');
        config(['app.url' => 'https://florea-admin.example.test']);
        $this->actingAs(User::factory()->create());
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'id' => 'rose-box', 'category_id' => 'bouquets', 'name_ar' => 'بوكس ورد', 'name_en' => 'Rose box',
            'desc_ar' => 'وصف', 'desc_en' => 'Desc', 'price' => 700, 'old_price' => '', 'lead_days' => 4,
            'visible' => 1, 'best' => 0,
        ], $over);
    }

    private function firstCategory(): string
    {
        return Product::where('id', 'bouquet-tulip')->value('category_id');
    }

    private function upload(string $id, int $n = 1)
    {
        return $this->post("/admin/products/$id/images", [
            'w1200' => UploadedFile::fake()->image('a.webp', 1200, 1500),
            'w800' => UploadedFile::fake()->image('b.webp', 800, 1000),
            'w400' => UploadedFile::fake()->image('c.webp', 400, 500),
        ], ['Accept' => 'application/json']);
    }

    public function test_guest_cannot_reach_products(): void
    {
        auth()->logout();
        $this->get('/admin/products')->assertRedirect('/admin/login?next=%2Fadmin%2Fproducts');
    }

    public function test_list_renders_cards_and_filters_by_category(): void
    {
        $cat = $this->firstCategory();
        $this->get('/admin/products')->assertOk()->assertSee('bouquet-tulip', false)->assertSee('ظاهر');
        $html = $this->get('/admin/products?cat='.$cat)->assertOk()->getContent();
        $this->assertStringContainsString('زوّد منتج', $html);
    }

    public function test_empty_category_shows_empty_state_with_add_button(): void
    {
        Category::create(['id' => 'empty-cat', 'icon' => 'gift-tag', 'name_ar' => 'فاضية', 'name_en' => 'Empty', 'sort' => 99, 'visible' => true]);
        $this->get('/admin/products?cat=empty-cat')->assertOk()->assertSee('لسه مفيش منتجات', false)->assertSee('زوّد منتج');
    }

    public function test_a_group_is_saved_only_inside_its_own_category(): void
    {
        $this->post('/admin/products', $this->payload(['sub' => 'box']))->assertRedirect();
        $this->assertSame('box', Product::find('rose-box')->sub);
        $this->get('/admin/products/rose-box/edit')->assertOk()->assertSee('<option value="box" selected>', false);

        $this->put('/admin/products/rose-box', $this->payload(['category_id' => 'medals', 'sub' => 'box', 'visible' => 0]))->assertRedirect();
        $this->assertNull(Product::find('rose-box')->sub);
    }

    public function test_create_product_appears_in_catalog(): void
    {
        $this->post('/admin/products', $this->payload(['category_id' => $this->firstCategory()]))
            ->assertRedirect('/admin/products/rose-box/edit');

        $this->assertFalse((bool) Product::find('rose-box')->visible);
        $this->assertNull(collect($this->getJson('/api/catalog')->json('products'))->firstWhere('id', 'rose-box'), 'no image yet: never public');

        $this->postJson('/admin/products/rose-box/toggle', ['field' => 'visible'])->assertStatus(422)->assertJsonValidationErrors('visible');
        $this->putJson('/admin/products/rose-box', $this->payload(['category_id' => $this->firstCategory(), 'visible' => 1]))->assertStatus(422)->assertJsonValidationErrors('visible');

        Storage::fake('public');
        $this->upload('rose-box')->assertOk();
        $this->postJson('/admin/products/rose-box/toggle', ['field' => 'visible'])->assertJson(['visible' => true]);

        $row = collect($this->getJson('/api/catalog')->json('products'))->firstWhere('id', 'rose-box');
        $this->assertNotNull($row);
        $this->assertSame(700, $row['price']);
        $this->assertSame(4, $row['leadDays']);
        $this->assertNull($row['old']);
    }

    public function test_ajax_create_returns_redirect_json(): void
    {
        $this->postJson('/admin/products', $this->payload(['category_id' => $this->firstCategory()]))
            ->assertOk()->assertJson(['redirect' => url('/admin/products/rose-box/edit')]);
    }

    public function test_id_is_slug_unique_and_immutable(): void
    {
        $cat = $this->firstCategory();
        $this->postJson('/admin/products', $this->payload(['id' => 'Rose Box', 'category_id' => $cat]))->assertJsonValidationErrors('id');
        $this->postJson('/admin/products', $this->payload(['id' => 'bouquet-tulip', 'category_id' => $cat]))->assertJsonValidationErrors('id');

        Product::where('id', 'bouquet-tulip')->delete();
        $this->postJson('/admin/products', $this->payload(['id' => 'bouquet-tulip', 'category_id' => $cat]))
            ->assertJsonValidationErrors('id');
        Product::withTrashed()->where('id', 'bouquet-tulip')->restore();

        $this->putJson('/admin/products/bouquet-tulip', $this->payload(['id' => 'renamed', 'category_id' => $cat, 'name_ar' => 'اسم جديد']))->assertOk();
        $this->assertSame('اسم جديد', Product::find('bouquet-tulip')->name_ar);
        $this->assertNull(Product::find('renamed'));
    }

    public function test_old_price_must_exceed_price(): void
    {
        $this->postJson('/admin/products', $this->payload(['category_id' => $this->firstCategory(), 'price' => 500, 'old_price' => 400]))
            ->assertJsonValidationErrors('old_price');
        $this->postJson('/admin/products', $this->payload(['category_id' => $this->firstCategory(), 'price' => 500, 'old_price' => 600]))->assertOk();
    }

    public function test_numeric_and_category_limits(): void
    {
        $cat = $this->firstCategory();
        $this->postJson('/admin/products', $this->payload(['category_id' => $cat, 'price' => 100001]))->assertJsonValidationErrors('price');
        $this->postJson('/admin/products', $this->payload(['category_id' => $cat, 'lead_days' => 0]))->assertJsonValidationErrors('lead_days');
        $this->postJson('/admin/products', $this->payload(['category_id' => $cat, 'lead_days' => 31]))->assertJsonValidationErrors('lead_days');
        $this->postJson('/admin/products', $this->payload(['category_id' => $cat, 'price' => 0]))->assertJsonValidationErrors('price');
        $this->postJson('/admin/products', $this->payload(['category_id' => $cat, 'desc_ar' => '']))->assertJsonValidationErrors('desc_ar');
        $this->postJson('/admin/products', $this->payload(['category_id' => $cat, 'desc_en' => '']))->assertJsonValidationErrors('desc_en');
        $this->postJson('/admin/products', $this->payload(['category_id' => $cat, 'lead_days' => 30]))->assertOk();
        $this->postJson('/admin/products', $this->payload(['category_id' => 'nope']))->assertJsonValidationErrors('category_id');
        $this->postJson('/admin/products', $this->payload(['category_id' => $cat, 'name_ar' => '']))->assertJsonValidationErrors('name_ar');
    }

    public function test_toggle_visible_hides_from_catalog(): void
    {
        $this->postJson('/admin/products/bouquet-tulip/toggle', ['field' => 'visible'])->assertJson(['visible' => false]);
        $ids = collect($this->getJson('/api/catalog')->json('products'))->pluck('id');
        $this->assertFalse($ids->contains('bouquet-tulip'));

        $this->postJson('/admin/products/bouquet-tulip/toggle', ['field' => 'best'])->assertJsonStructure(['visible', 'best']);
        $this->postJson('/admin/products/bouquet-tulip/toggle', ['field' => 'price'])->assertStatus(422);
    }

    public function test_new_flag_toggles_and_reaches_catalog(): void
    {
        $flag = fn () => collect($this->getJson('/api/catalog')->json('products'))->firstWhere('id', 'bouquet-tulip')['new'];
        $this->assertFalse($flag());
        $this->postJson('/admin/products/bouquet-tulip/toggle', ['field' => 'is_new'])->assertJson(['is_new' => true, 'visible' => true]);
        $this->assertTrue($flag());
        $this->get('/admin/products')->assertSee('شيله من وصل جديد')->assertSee('حطه في وصل جديد');

        $this->putJson('/admin/products/bouquet-tulip', $this->payload(['id' => 'bouquet-tulip', 'category_id' => $this->firstCategory(), 'is_new' => 0]))->assertOk();
        $this->assertFalse($flag());
    }

    public function test_delete_is_soft(): void
    {
        $this->delete('/admin/products/bouquet-tulip')->assertRedirect();
        $this->assertSoftDeleted('products', ['id' => 'bouquet-tulip']);
        $ids = collect($this->getJson('/api/catalog')->json('products'))->pluck('id');
        $this->assertFalse($ids->contains('bouquet-tulip'));
    }

    public function test_upload_stores_three_sizes_and_appends_800_url(): void
    {
        Storage::fake('public');
        $before = count(Product::find('bouquet-tulip')->images);

        $res = $this->upload('bouquet-tulip')->assertOk();
        $images = Product::find('bouquet-tulip')->images;

        $this->assertCount($before + 1, $images);
        $url = end($images);
        $this->assertStringEndsWith('-800.webp', $url);
        $this->assertSame($url, end($res->json()['images']));
        $this->assertMatchesRegularExpression('#^https://florea-admin\.example\.test/storage/products/bouquet-tulip/[A-Za-z0-9]{20}-800\.webp$#', $url);
        $rel = substr($url, strlen('https://florea-admin.example.test/storage/'));
        foreach (['-1200', '-800', '-400'] as $size) {
            Storage::disk('public')->assertExists(str_replace('-800.webp', $size.'.webp', $rel));
        }
    }

    public function test_uploaded_image_is_exported_as_absolute_admin_url_and_seed_stays_relative(): void
    {
        Storage::fake('public');
        $this->upload('bouquet-tulip')->assertOk();

        $row = collect($this->getJson('/api/catalog')->json('products'))->firstWhere('id', 'bouquet-tulip');
        $last = end($row['images']);
        $this->assertStringStartsWith('https://florea-admin.example.test/storage/products/bouquet-tulip/', $last);
        $this->assertStringEndsWith('-800.webp', $last);
        $this->assertStringStartsWith('assets/', $row['images'][0]);

        $exported = json_decode(app(CatalogExporter::class)->toJson(), true);
        $this->assertContains($last, collect($exported['products'])->firstWhere('id', 'bouquet-tulip')['images']);
        $this->assertStringStartsWith('{', app(CatalogExporter::class)->toJson());
    }

    public function test_upload_rejects_non_webp_and_big(): void
    {
        Storage::fake('public');
        $ok = fn () => UploadedFile::fake()->image('a.webp', 400, 500);
        $this->post('/admin/products/bouquet-tulip/images', ['w1200' => $ok(), 'w800' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'), 'w400' => $ok()], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('w800');
        $this->post('/admin/products/bouquet-tulip/images', ['w1200' => $ok(), 'w800' => UploadedFile::fake()->create('a.webp', 4000, 'image/webp'), 'w400' => $ok()], ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->post('/admin/products/bouquet-tulip/images', ['w1200' => $ok()], ['Accept' => 'application/json'])->assertStatus(422);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_reorder_requires_full_permutation(): void
    {
        Storage::fake('public');
        $this->upload('bouquet-tulip');
        $p = Product::find('bouquet-tulip');
        $n = count($p->images);
        $this->assertGreaterThanOrEqual(2, $n);

        $order = array_reverse(range(0, $n - 1));
        $this->putJson('/admin/products/bouquet-tulip/images', ['order' => $order])->assertOk();
        $this->assertSame(array_reverse($p->images), Product::find('bouquet-tulip')->images);

        $this->putJson('/admin/products/bouquet-tulip/images', ['order' => array_fill(0, $n, 0)])->assertStatus(422);
        $this->putJson('/admin/products/bouquet-tulip/images', ['order' => [0]])->assertStatus(422);
        $this->putJson('/admin/products/bouquet-tulip/images', ['order' => range(1, $n)])->assertStatus(422);
    }

    public function test_delete_uploaded_image_removes_files_but_seed_image_only_unlinks(): void
    {
        Storage::fake('public');
        $this->upload('bouquet-tulip');
        $p = Product::find('bouquet-tulip');
        $images = $p->images;
        $uploadedIndex = count($images) - 1;
        $rel = substr(end($images), strlen('https://florea-admin.example.test/storage/'));

        $this->deleteJson("/admin/products/bouquet-tulip/images/$uploadedIndex")->assertOk();
        foreach (['-1200', '-800', '-400'] as $size) {
            Storage::disk('public')->assertMissing(str_replace('-800.webp', $size.'.webp', $rel));
        }
        $this->assertCount($uploadedIndex, Product::find('bouquet-tulip')->images);

        // Seed image: only unlinked; nothing on the disk is touched.
        Storage::disk('public')->put('products/other/keep-800.webp', 'x');
        $this->deleteJson('/admin/products/bouquet-tulip/images/0')->assertOk();
        Storage::disk('public')->assertExists('products/other/keep-800.webp');
        $this->deleteJson('/admin/products/bouquet-tulip/images/99')->assertStatus(404);
    }

    public function test_tampered_image_url_never_deletes_foreign_files(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/other/aaaaaaaaaaaaaaaaaaaa-800.webp', 'x');
        $p = Product::find('bouquet-tulip');
        $p->images = ['https://florea-admin.example.test/storage/products/other/aaaaaaaaaaaaaaaaaaaa-800.webp', 'assets/img/products/x-800.webp'];
        $p->save();

        $this->deleteJson('/admin/products/bouquet-tulip/images/0')->assertOk();
        Storage::disk('public')->assertExists('products/other/aaaaaaaaaaaaaaaaaaaa-800.webp');
    }

    /** @param  array<string, mixed>  $over */
    private function replaceAt(string $id, int $index, array $over = [])
    {
        return $this->post("/admin/products/$id/images/$index", array_merge([
            'w1200' => UploadedFile::fake()->image('a.webp', 1200, 1500),
            'w800' => UploadedFile::fake()->image('b.webp', 800, 1000),
            'w400' => UploadedFile::fake()->image('c.webp', 400, 500),
            'seen' => Product::find($id)->imageUrls()[$index] ?? 'x',
        ], $over), ['Accept' => 'application/json']);
    }

    /** @return list<string> the three files of an uploaded photo, on the public disk */
    private function files(string $url): array
    {
        $rel = substr($url, strlen('https://florea-admin.example.test/storage/'));

        return array_map(fn ($size) => str_replace('-800.webp', "-$size.webp", $rel), [1200, 800, 400]);
    }

    public function test_replacing_an_uploaded_photo_keeps_its_place_and_removes_only_its_old_files(): void
    {
        Storage::fake('public');
        $this->upload('bouquet-tulip');
        $this->upload('bouquet-tulip');
        $before = Product::find('bouquet-tulip')->images;
        $at = count($before) - 2;

        $res = $this->replaceAt('bouquet-tulip', $at)->assertOk();

        $p = Product::find('bouquet-tulip');
        $this->assertSame($p->imageUrls(), $res->json('images'));
        $this->assertNotSame($before[$at], $p->images[$at]);
        $this->assertSame(array_replace($before, [$at => $p->images[$at]]), $p->images);
        Storage::disk('public')->assertExists($this->files($p->images[$at]));
        Storage::disk('public')->assertExists($this->files(end($before)));
        Storage::disk('public')->assertMissing($this->files($before[$at]));
        $this->assertCount(6, Storage::disk('public')->allFiles());
    }

    public function test_replacing_a_seed_photo_or_a_tampered_address_removes_no_file(): void
    {
        Storage::fake('public');
        $other = 'products/other/aaaaaaaaaaaaaaaaaaaa-800.webp';
        Storage::disk('public')->put($other, 'x');
        $seed = base_path('../'.Product::find('bouquet-tulip')->images[0]);
        $this->assertFileExists($seed);

        $this->replaceAt('bouquet-tulip', 0)->assertOk();
        $this->assertFileExists($seed);
        Storage::disk('public')->assertExists($other);

        Product::find('bouquet-tulip')->update(['images' => ['https://florea-admin.example.test/storage/'.$other]]);
        $this->replaceAt('bouquet-tulip', 0)->assertOk();
        Storage::disk('public')->assertExists($other);
        $this->assertStringContainsString('/storage/products/bouquet-tulip/', Product::find('bouquet-tulip')->images[0]);
    }

    public function test_a_refused_replacement_changes_nothing(): void
    {
        Storage::fake('public');
        $this->upload('bouquet-tulip');
        $p = Product::find('bouquet-tulip');
        $at = count($p->images) - 1;
        $files = Storage::disk('public')->allFiles();

        $this->replaceAt('bouquet-tulip', $at, ['w800' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertStatus(422)->assertJsonValidationErrors('w800');
        $this->replaceAt('bouquet-tulip', $at, ['w400' => null])->assertStatus(422)->assertJsonValidationErrors('w400');
        $this->replaceAt('bouquet-tulip', $at, ['seen' => ''])->assertStatus(422)->assertJsonValidationErrors(['seen' => 'حدّث الصفحة وجرّب تاني.']);
        // the list was changed from another page: the one that asked gets it as it is now
        $this->replaceAt('bouquet-tulip', $at, ['seen' => $p->imageUrls()[0]])->assertStatus(409)->assertJson(['images' => $p->imageUrls()])->assertJsonStructure(['message']);
        $this->replaceAt('bouquet-tulip', 99)->assertStatus(404)->assertJson(['images' => $p->imageUrls()]);
        $this->replaceAt('bouquet-tulip', $at, ['w800' => UploadedFile::fake()->createWithContent('a.jpg', "\xFF\xD8\xFF\xE0broken")])->assertStatus(422);

        // the list cannot be saved
        Product::saving(fn () => throw new \RuntimeException('no'));
        $this->replaceAt('bouquet-tulip', $at)->assertStatus(500);
        Product::flushEventListeners();

        $this->assertSame($p->images, Product::find('bouquet-tulip')->images);
        $this->assertSame($files, Storage::disk('public')->allFiles());
        auth()->logout();
        $this->replaceAt('bouquet-tulip', $at)->assertUnauthorized();
        $this->assertSame($files, Storage::disk('public')->allFiles());
    }

    public function test_a_photo_is_read_through_the_dashboard_in_its_biggest_size_and_never_from_outside_the_store(): void
    {
        Storage::fake('public');
        $this->upload('bouquet-tulip');
        $images = Product::find('bouquet-tulip')->images;
        $read = fn (int $i) => $this->get("/admin/products/bouquet-tulip/images/$i/file");

        $seed = $read(0)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->assertFileEquals(base_path('../'.$images[0]), $seed->baseResponse->getFile()->getPathname());
        $this->assertSame(1200, getimagesize($read(count($images) - 1)->assertOk()->baseResponse->getFile()->getPathname())[0]);
        $read(99)->assertNotFound();

        $root = storage_path('framework/testing/photo-'.getmypid());
        File::ensureDirectoryExists($root.'/store');
        File::copy(base_path('../'.$images[0]), $root.'/outside.webp');
        File::copy(base_path('../'.$images[0]), $root.'/store/inside.webp');
        File::put($root.'/store/secret.webp', 'not a photo');
        config(['florea.store_dir' => $root.'/store']);
        Product::find('bouquet-tulip')->update(['images' => ['inside.webp', '../outside.webp', 'secret.webp', 'missing.webp', 'https://example.test/x.webp']]);
        try {
            $read(0)->assertOk();
            foreach ([1, 2, 3, 4] as $i) {
                $read($i)->assertNotFound();
            }
        } finally {
            File::deleteDirectory($root);
        }

        auth()->logout();
        $read(0)->assertRedirect();
    }

    public function test_product_without_images_is_excluded_from_catalog_and_backup(): void
    {
        Product::where('id', 'bouquet-tulip')->update(['images' => []]);

        $this->assertNull(collect($this->getJson('/api/catalog')->json('products'))->firstWhere('id', 'bouquet-tulip'));
        $this->assertStringNotContainsString('"id": "bouquet-tulip"', app(CatalogExporter::class)->toJson());
        $this->postJson('/admin/products/bouquet-tulip/toggle', ['field' => 'visible'])->assertJson(['visible' => false]);
        $this->postJson('/admin/products/bouquet-tulip/toggle', ['field' => 'visible'])->assertStatus(422);
    }

    public function test_jpeg_upload_is_converted_to_webp_files(): void
    {
        Storage::fake('public');
        $this->post('/admin/products/bouquet-tulip/images', [
            'w1200' => UploadedFile::fake()->image('a.jpg', 1200, 1500),
            'w800' => UploadedFile::fake()->image('b.jpg', 800, 1000),
            'w400' => UploadedFile::fake()->image('c.jpg', 400, 500),
        ], ['Accept' => 'application/json'])->assertOk();

        $imgs = Product::find('bouquet-tulip')->images;
        $url = end($imgs);
        $rel = substr($url, strlen('https://florea-admin.example.test/storage/'));
        foreach (['-1200', '-800', '-400'] as $size) {
            $bytes = Storage::disk('public')->get(str_replace('-800.webp', $size.'.webp', $rel));
            $this->assertSame('RIFF', substr($bytes, 0, 4));
            $this->assertSame('WEBP', substr($bytes, 8, 4));
        }
    }

    public function test_validation_messages_are_arabic(): void
    {
        $r = $this->postJson('/admin/products', $this->payload(['category_id' => $this->firstCategory(), 'price' => 500, 'old_price' => 400]));
        $msg = $r->json('errors.old_price.0');
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $msg);
        $this->assertDoesNotMatchRegularExpression('/[A-Za-z]{4,}/', $msg);
    }

    public function test_ids_must_be_kebab_case(): void
    {
        $cat = $this->firstCategory();
        foreach (['a--b', '-x', 'x-', 'ab-'] as $bad) {
            $this->postJson('/admin/products', $this->payload(['id' => $bad, 'category_id' => $cat]))->assertJsonValidationErrors('id');
        }
        $this->postJson('/admin/products', $this->payload(['id' => 'a-b-2', 'category_id' => $cat]))->assertOk();
    }

    public function test_the_form_shows_what_a_good_photo_is_and_how_the_shared_link_looks(): void
    {
        $this->get('/admin/products/bouquet-tulip/edit')->assertOk()
            ->assertSee('admin/photo-example.webp', false)->assertSee('admin/photo-fit.js', false)->assertSee('admin/photo-edit.js', false)->assertSee('1200×1500')
            ->assertSee(url('/admin/products/bouquet-tulip/share.jpg'), false);
        foreach (['photo-example.webp', 'photo-fit.js', 'photo-edit.js'] as $file) {
            $this->assertFileExists(public_path('admin/'.$file));
        }

        $jpeg = $this->get('/admin/products/bouquet-tulip/share.jpg')->assertOk()->assertHeader('Content-Type', 'image/jpeg')->getContent();
        $this->assertSame([1200, 630], array_slice(getimagesizefromstring($jpeg), 0, 2));

        Product::find('bouquet-tulip')->update(['images' => []]);
        $this->get('/admin/products/bouquet-tulip/share.jpg')->assertNotFound();
        auth()->logout();
        $this->get('/admin/products/bouquet-tulip/share.jpg')->assertRedirect();
    }
}
