<?php

namespace Tests\Feature\Sizes;

use App\Models\Product;
use App\Models\ProductSize;
use App\Support\Handmade;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** «المقاسات والأسعار» in the dashboard: what the product's form saves, what it refuses and where, and the pages that pick a size. */
class FormTest extends TestCase
{
    use RefreshDatabase, SizeFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sizedProduct();
        $this->actingAs($this->owner());
    }

    private function save(array $over): TestResponse
    {
        $p = $this->product->refresh();

        return $this->putJson("/admin/products/{$p->id}", $over + ['category_id' => $p->category_id, 'name_ar' => $p->name_ar, 'name_en' => $p->name_en,
            'desc_ar' => $p->desc_ar, 'desc_en' => $p->desc_en, 'price' => $p->price, 'lead_days' => $p->lead_days, 'visible' => 1, 'sizes_form' => 1, 'sizes_on' => 1]);
    }

    /** @return array<string, mixed> a size as the form sends it back */
    private function row(ProductSize $z, array $over = []): array
    {
        return $over + ['id' => $z->id, 'name_ar' => $z->name_ar, 'price' => $z->price, 'stock' => $z->stock ?? '', 'stock_was' => $z->stock ?? '', 'available' => 1, 'unit' => 'cm'];
    }

    public function test_sizes_are_added_edited_ordered_stopped_and_deleted_in_one_save(): void
    {
        $photo = $this->product->imageUrls()[0];
        $this->save(['size_default' => 1, 'sizes' => [
            ['name_ar' => 'جامبو', 'name_en' => 'Jumbo', 'price' => '٩٠٠', 'length_from' => '١٢٫٥', 'length_to' => '20', 'unit' => 'm', 'stock' => '', 'available' => 1,
                'discount' => 'own', 'discount_percent' => '15', 'lead_days' => '7', 'images' => [$photo, 'https://elsewhere.example/x.webp']],
            $this->row($this->medium, ['price' => 320, 'discount' => 'none', 'discount_percent' => '99']),
            $this->row($this->small, ['available' => 0]),
        ]])->assertOk()->assertJsonCount(3, 'sizes');

        $sizes = $this->product->refresh()->sizes;
        $this->assertSame(['جامبو', 'متوسط', 'صغير'], $sizes->pluck('name_ar')->all());
        $new = $sizes[0];
        $this->assertSame([900, 12.5, 20.0, 'm', null, 15, 7, true], [$new->price, (float) $new->length_from, (float) $new->length_to, $new->unit, $new->stock, $new->discount_percent, $new->lead_days, $new->available]);
        $this->assertSame([$this->product->images[0]], $new->images);
        $this->assertSame([320, 0, true], [$sizes[1]->price, $sizes[1]->discount_percent, $sizes[1]->is_default]);
        $this->assertFalse($sizes[2]->available);
        $this->assertSoftDeleted($this->large);
        $this->assertSame(590, $this->product->price);
    }

    public function test_pieces_sold_while_the_form_was_open_stay_sold(): void
    {
        $rows = [$this->row($this->medium, ['stock' => 5])]; // opened at 3, two more were made
        $this->placed([['size_id' => $this->medium->id, 'qty' => 2]]);
        $this->save(['sizes' => $rows])->assertOk()->assertJsonPath('sizes.0.stock', 3);
        $this->assertSame(3, $this->stock($this->medium));
    }

    public function test_what_is_wrong_is_said_at_its_own_field_and_nothing_is_saved(): void
    {
        $this->save(['sizes' => [
            ['name_ar' => '', 'price' => '', 'length_from' => '30', 'length_to' => '20'],
            ['name_ar' => 'صغير', 'price' => 100, 'old_price' => 90, 'width_to' => 5, 'stock' => -1, 'discount' => 'own', 'discount_percent' => ''],
            ['name_ar' => 'صغير', 'price' => 100, 'height_from' => 'طويل'],
        ]])->assertUnprocessable()->assertJsonValidationErrors(['sizes.0.name_ar', 'sizes.0.price', 'sizes.0.length_to', 'sizes.1.old_price', 'sizes.1.width_from',
            'sizes.1.stock', 'sizes.1.discount_percent', 'sizes.2.name_ar', 'sizes.2.height_from']);
        $this->save(['sizes' => []])->assertJsonValidationErrors(['sizes' => 'ضيف مقاس واحد على الأقل']);
        $this->save(['sizes_on' => 0, 'custom' => ['on' => 1, 'mode' => 'area', 'per' => '']])->assertJsonValidationErrors('custom.per');
        $this->assertSame([150, 300, 450], $this->product->refresh()->sizes->pluck('price')->all());
    }

    public function test_switched_off_the_sizes_are_kept_and_an_empty_row_is_not_an_error(): void
    {
        $rows = array_map(fn ($z) => $this->row($z), [$this->small, $this->medium, $this->large]);
        $this->save(['sizes_on' => 0, 'sizes' => [...$rows, ['name_ar' => '', 'price' => '', 'available' => 1]]])->assertOk();
        $this->assertCount(3, $this->product->refresh()->sizes);
        $this->assertSame(590, $this->product->salePrice());
        $this->assertArrayNotHasKey('sizes', $this->inStore());
    }

    public function test_a_save_without_the_sizes_part_touches_none_of_it(): void
    {
        $p = $this->product;
        $this->putJson("/admin/products/{$p->id}", ['category_id' => $p->category_id, 'name_ar' => 'اسم تاني', 'name_en' => $p->name_en, 'desc_ar' => 'وصف', 'desc_en' => 'Desc', 'price' => 590, 'lead_days' => 3, 'visible' => 1])->assertOk();
        $this->assertTrue($p->refresh()->sizes_on);
        $this->assertCount(3, $p->sizes);
    }

    public function test_dimensions_notice_and_special_size_of_a_product_with_one_size(): void
    {
        $this->save(['sizes_on' => 0, 'dims' => ['length_from' => '40', 'width_from' => '30', 'width_to' => '35', 'unit' => 'cm'], 'handmade_note' => 1,
            'custom' => ['on' => 1, 'mode' => 'area', 'per' => 600, 'min' => 200, 'max_l' => 200]])->assertOk();
        $p = $this->inStore();
        $this->assertSame(Handmade::TEXT, $p['hand']);
        $this->assertSame(['mode' => 'area', 'per' => 600, 'min' => 200, 'extra' => 0, 'maxL' => 200], $p['customSize']);
        $this->assertArrayHasKey('dims', $p);
        $this->get("/admin/products/{$this->product->id}/edit")->assertOk()->assertSee('المقاسات والأسعار')->assertSee('المقاسات والأبعاد');
    }

    public function test_a_new_product_can_start_with_sizes_and_no_price_of_its_own(): void
    {
        $this->postJson('/admin/products', ['id' => 'rose-box', 'category_id' => $this->product->category_id, 'name_ar' => 'بوكس ورد', 'name_en' => 'Rose box', 'desc_ar' => 'وصف', 'desc_en' => 'Desc', 'price' => '', 'lead_days' => 4,
            'sizes_form' => 1, 'sizes_on' => 1, 'sizes' => [['name_ar' => 'كبير', 'price' => 400, 'available' => 1], ['name_ar' => 'صغير', 'price' => 250, 'available' => 1]]])->assertOk();
        $this->assertSame([250, 250, 2], [($p = Product::find('rose-box'))->price, $p->salePrice(), $p->sizes->count()]);
        $this->get('/admin/products/create')->assertOk();
    }

    public function test_the_shops_price_view_is_a_setting(): void
    {
        $this->assertSame('from', $this->inStore()['priceView']);
        $this->putJson('/admin/settings', ['price_display' => 'max'])->assertJsonValidationErrors('price_display');
        $this->get('/admin/settings')->assertOk()->assertSee('name="price_display"', false);
    }

    public function test_the_pages_that_pick_a_size_offer_them(): void
    {
        $this->get('/admin/orders/create')->assertOk()->assertSee('متوسط');
        $order = $this->placed([['size_id' => $this->small->id]]);
        $this->get("/admin/orders/{$order->id}")->assertOk()->assertSee('25–30 × 15 سم')->assertSee('متوسط');
        $this->get('/admin/products')->assertOk();
        $this->get('/admin/popup')->assertOk();
        $this->product->update(['cost' => null]);
        $this->get('/admin/costs')->assertOk()->assertSee('مقاسات، من');
    }

    public function test_the_longest_words_the_form_takes_fit_their_columns(): void
    {
        // SQLite keeps any length, so the columns are read from the migration itself
        $migration = file_get_contents(database_path('migrations/2026_12_26_000001_add_product_sizes.php'));
        $form = file_get_contents(app_path('Services/SizesForm.php'));
        foreach (['name_ar', 'name_en', 'note_ar', 'note_en', 'sku'] as $field) {
            preg_match("/string\\('$field', (\\d+)\\)/", $migration, $column);
            preg_match("/'sizes\\.\\*\\.$field' => \\[.*'max:(\\d+)'/", $form, $rule);
            $this->assertGreaterThanOrEqual((int) $rule[1], (int) $column[1], $field);
        }
    }
}
