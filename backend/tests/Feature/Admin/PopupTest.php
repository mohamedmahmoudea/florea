<?php

namespace Tests\Feature\Admin;

use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;

class PopupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('florea:import-catalog');
    }

    private function form(array $over = []): array
    {
        return array_merge([
            'on' => '1', 'style' => 'list', 'product' => 'set-rose-letter',
            'title_ar' => 'وايت فرايداي 🤍', 'title_en' => 'White Friday 🤍',
            'items' => ['set-rose-letter'],
            'cta_ar' => 'شوف العروض', 'cta_en' => 'See the offers', 'link' => '#shop',
            'start' => '2026-12-01', 'end' => '2026-12-31',
        ], $over);
    }

    private function popup(): array
    {
        return $this->getJson('/api/catalog')->json('settings.popup');
    }

    private function order(): Order
    {
        $this->postJson('/api/orders', [
            'client_ref' => (string) Str::uuid(),
            'customer' => ['name' => 'سلمى', 'phone' => '01012345678', 'governorate' => 'القاهرة'],
            'items' => [['kind' => 'product', 'product_id' => 'set-rose-letter', 'qty' => 1]],
            'website' => '',
        ])->assertCreated();

        return Order::latest('id')->firstOrFail();
    }

    public function test_default_is_todays_photo_popup_and_the_order_charges_its_price(): void
    {
        $p = $this->popup();
        $this->assertTrue($p['on']);
        $this->assertSame('photo', $p['style']);
        $this->assertSame('set-rose-letter', $p['product']);
        $offer = collect($this->getJson('/api/catalog')->json('products'))->firstWhere('id', 'set-rose-letter');
        $this->assertSame([580, 630], [$offer['price'], $offer['old']]);
        $this->assertSame(580, $this->order()->items()->first()->unit_price);
    }

    public function test_ending_the_offer_on_the_product_ends_the_price_and_the_popup(): void
    {
        // the popup reads its prices from the product: no old price, no popup (offer.js); the order charges the new price
        Product::find('set-rose-letter')->update(['price' => 630, 'old_price' => null]);
        $offer = collect($this->getJson('/api/catalog')->json('products'))->firstWhere('id', 'set-rose-letter');
        $this->assertNull($offer['old']);
        $this->assertSame(630, $this->order()->items()->first()->unit_price);

        Product::find('set-rose-letter')->update(['visible' => false]);
        $this->assertNotContains('set-rose-letter', collect($this->getJson('/api/catalog')->json('products'))->pluck('id'));
    }

    public function test_admin_saves_a_list_popup_and_the_store_reads_it(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/admin/popup')->assertOk()->assertSee('نافذة العروض')->assertSee('كل سطر في القائمة منتج عليه خصم فعلًا')
            ->assertSee('name="items[]" value="set-rose-letter"', false)->assertDontSee('name="items[]" value="bouquet-tulip"', false)
            ->assertDontSee('lines_ar');
        $before = $this->popup()['version'];

        $this->put('/admin/popup', $this->form())->assertRedirect('/admin/popup');

        $p = $this->popup();
        $this->assertSame('list', $p['style']);
        $this->assertSame('وايت فرايداي 🤍', $p['title']['ar']);
        $this->assertSame(['set-rose-letter'], $p['items']);
        $this->assertArrayNotHasKey('lines', $p); // no free text: the store writes each line from the product
        $this->assertSame(['#shop', '2026-12-01', '2026-12-31'], [$p['link'], $p['start'], $p['end']]);
        $this->assertNotSame($before, $p['version']);

        $this->put('/admin/popup', $this->form())->assertRedirect();
        $this->assertSame($p['version'], $this->popup()['version']); // same content, same version: not shown again
    }

    /** The rule: an offer written in the popup is one the bag applies. A list line is a product with a real discount, or it is refused. */
    public function test_a_list_line_is_always_a_price_the_order_charges(): void
    {
        $this->actingAs(User::factory()->create());
        // no discount on the product: it cannot be offered
        $this->put('/admin/popup', $this->form(['items' => ['bouquet-tulip']]))->assertSessionHasErrors('items');
        $this->put('/admin/popup', $this->form(['items' => ['set-rose-letter', 'bouquet-tulip']]))->assertSessionHasErrors('items');
        $this->put('/admin/popup', $this->form(['items' => ['nope']]))->assertSessionHasErrors('items');
        $this->assertSame('photo', $this->popup()['style']);

        // a real discount made in «المنتجات» can be offered, and the order charges the price the line shows
        Product::find('bouquet-tulip')->update(['price' => 500, 'old_price' => 590]);
        $this->put('/admin/popup', $this->form(['items' => ['set-rose-letter', 'bouquet-tulip']]))->assertSessionHasNoErrors();
        $catalog = $this->getJson('/api/catalog')->json();
        $this->assertSame(['set-rose-letter', 'bouquet-tulip'], $catalog['settings']['popup']['items']);
        foreach ($catalog['settings']['popup']['items'] as $id) {
            $line = collect($catalog['products'])->firstWhere('id', $id);
            $this->assertGreaterThan($line['price'], $line['old']);
        }
        $this->assertSame(580, $this->order()->items()->first()->unit_price);

        // the offer ends on the product: the catalog has no old price for it any more, so offer.js drops the line
        Product::find('bouquet-tulip')->update(['price' => 590, 'old_price' => null]);
        $this->assertNull(collect($this->getJson('/api/catalog')->json('products'))->firstWhere('id', 'bouquet-tulip')['old']);
        // a hidden product is not offered either
        Product::find('set-rose-letter')->update(['visible' => false]);
        $this->put('/admin/popup', $this->form())->assertSessionHasErrors('items');
    }

    public function test_how_often_it_comes_back_is_saved_and_is_not_new_content(): void
    {
        $this->actingAs(User::factory()->create());
        $this->assertArrayNotHasKey('repeat', $this->popup()); // every visit is the usual, and is not said
        $this->put('/admin/popup', $this->form())->assertSessionHasNoErrors();
        $version = $this->popup()['version'];

        $this->put('/admin/popup', $this->form(['repeat' => 'days', 'days' => '14']))->assertSessionHasNoErrors();
        $this->assertSame([14, $version], [$this->popup()['days'], $this->popup()['version']]);
        $this->put('/admin/popup', $this->form(['repeat' => 'once', 'days' => '']))->assertSessionHasNoErrors();
        $this->assertSame(['once', 14, $version], [$this->popup()['repeat'], $this->popup()['days'], $this->popup()['version']]);
        $this->put('/admin/popup', $this->form())->assertSessionHasNoErrors(); // a form without them leaves them
        $this->assertSame('once', $this->popup()['repeat']);

        $this->get('/admin/popup')->assertOk()->assertSee('<option value="once" selected>مرة واحدة لكل زائر</option>', false);

        foreach ([['repeat' => 'always'], ['repeat' => 'days', 'days' => ''], ['repeat' => 'days', 'days' => '0'], ['repeat' => 'days', 'days' => '31']] as $bad) {
            $this->put('/admin/popup', $this->form($bad))->assertSessionHasErrors(isset($bad['days']) ? 'days' : 'repeat');
        }
    }

    public function test_free_text_lines_from_an_older_setting_are_dropped(): void
    {
        Setting::current()->update(['popup' => ['on' => true, 'style' => 'list', 'title' => ['ar' => 'عروض', 'en' => ''], 'lines' => ['ar' => ['كل حاجة بنص التمن'], 'en' => []]]]);
        $p = $this->popup();
        $this->assertArrayNotHasKey('lines', $p);
        $this->assertSame([], $p['items']); // nothing to list: offer.js shows no popup
    }

    public function test_the_popup_can_be_switched_off(): void
    {
        $this->actingAs(User::factory()->create());
        $this->put('/admin/popup', $this->form(['on' => null, 'style' => 'photo']))->assertRedirect();
        $this->assertFalse($this->popup()['on']);
        $this->assertFalse(Setting::current()->popup['on']);
    }

    public function test_the_form_refuses_what_the_store_could_not_show(): void
    {
        $this->actingAs(User::factory()->create());
        $bad = [
            ['title_ar' => ''],
            ['items' => []],
            ['items' => ['set-rose-letter', 'a', 'b', 'c', 'd', 'e', 'f']],
            ['link' => 'javascript:alert(1)'],
            ['link' => '//evil.example'],
            ['link' => 'http://example.com'],
            ['cta_ar' => ''],
            ['end' => '2026-11-01'],
            ['style' => 'banner'],
            ['style' => 'photo', 'product' => 'nope'],
        ];
        foreach ($bad as $over) {
            $this->put('/admin/popup', $this->form($over))->assertSessionHasErrors();
        }
        $this->assertSame('photo', $this->popup()['style']);
    }

    public function test_only_admins_reach_it(): void
    {
        $this->get('/admin/popup')->assertRedirect();
        $this->put('/admin/popup', $this->form())->assertRedirect();
        $this->assertSame('photo', $this->popup()['style']);
    }
}
