<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\MailLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\Attention;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** «محتاج منك» on «النهارده», and «اكتب التكلفة» behind its cost line. */
class AttentionTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->at('2026-12-14 13:00:00');
        config(['mail.default' => 'smtp', 'mail.from.address' => 'no-reply@floreahandmade.com']);
        Setting::current()->update(['whatsapp' => '201012314240', 'instagram' => 'florea.eg']);
        $this->category = Category::factory()->create();
        $this->actingAs(User::factory()->create());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function at(string $when): void
    {
        Carbon::setTestNow($when);
        CarbonImmutable::setTestNow($when);
    }

    private function product(string $id, array $over = []): Product
    {
        return Product::factory()->create($over + ['id' => $id, 'category_id' => $this->category->id, 'cost' => 100]);
    }

    /** @return array<string, int> key => count of what shows now */
    private function alerts(): array
    {
        return array_column(Attention::now()['shown'], 'count', 'key');
    }

    private function alert(string $key): array
    {
        return array_column(Attention::now()['shown'], null, 'key')[$key];
    }

    /** One of everything that should be said, beside its twins that should not. */
    private function mess(): void
    {
        $hiddenCategory = Category::factory()->create(['visible' => false]);
        $off = [['visible' => false], ['category_id' => $hiddenCategory->id]];
        foreach (['cost' => ['cost' => null], 'photo' => ['images' => []], 'text' => ['desc_ar' => ' '], 'english' => ['name_en' => 'وردة', 'name_ar' => 'وردة'], 'price' => ['price' => 0]] as $need => $lack) {
            $this->product("{$need}-a", $lack);
            $this->product("{$need}-b", $lack);
            foreach ($off as $i => $hide) {
                $this->product("{$need}-off-{$i}", $lack + $hide);
            }
            $this->product("{$need}-gone", $lack)->delete();
        }
        $this->product('english-c', ['desc_en' => '']);

        $order = fn (array $over) => Order::factory()->create($over);
        $order(['status' => 'new', 'created_at' => '2026-12-11 12:00:00']);
        $order(['status' => 'new', 'created_at' => '2026-12-14 12:00:00']);
        $order(['status' => 'in_progress', 'due_date' => '2026-12-13']);
        $order(['status' => 'ready', 'due_date' => '2026-12-14']); // today is not late
        $order(['status' => 'delivered', 'due_date' => '2026-12-01']);
        $order(['status' => 'cancelled', 'due_date' => '2026-12-01', 'price_pending' => true]);
        $p = $order(['status' => 'deposit_paid', 'price_pending' => true]);

        $log = fn (string $status, string $at, ?int $orderId, bool $test = false, string $key = 'order_received') => MailLog::forceCreate(['key' => $key, 'order_id' => $orderId, 'recipient' => 'a***@b.com', 'status' => $status, 'test' => $test, 'created_at' => $at]);
        $log('failed', '2026-12-13 10:00:00', $p->id);
        $log('failed', '2026-12-01 10:00:00', $p->id); // old
        $log('failed', '2026-12-13 10:00:00', null, true); // a test
        $log('failed', '2026-12-13 10:00:00', $p->id, key: 'order_confirmed');
        $log('sent', '2026-12-13 11:00:00', $p->id, key: 'order_confirmed'); // got through later
    }

    public function test_a_tidy_shop_gets_one_quiet_line(): void
    {
        $this->product('tulip');
        $this->assertSame([], $this->alerts());
        $this->get('/admin')->assertOk()->assertSee('كله تمام، مفيش حاجة ناقصة')->assertDontSee('محتاج منك');
        $this->getJson('/admin/badge')->assertExactJson(['new' => 0, 'urgent' => 0, 'unfinished' => 0, 'notices' => 0]);
    }

    public function test_each_count_is_the_rows_of_the_list_it_opens(): void
    {
        $this->mess();
        $alerts = $this->alerts();
        $this->assertSame(['orders_new' => 2, 'orders_late' => 1, 'orders_price' => 1, 'mail_failed' => 1, 'product_price' => 2, 'product_photo' => 2, 'product_cost' => 2, 'product_text' => 2, 'product_english' => 3], $alerts);

        foreach ($alerts as $key => $count) {
            $html = $this->get($this->alert($key)['url'])->assertOk()->getContent();
            $rows = match (true) {
                str_starts_with($key, 'orders_') => substr_count($html, 'class="card ocard"'),
                $key === 'mail_failed' => preg_match_all('/<li><span class="badge/', $html),
                $key === 'product_cost' => substr_count($html, 'data-cost-input'),
                default => substr_count($html, '<article class="pcard"'),
            };
            $this->assertSame($count, $rows, $key);
        }
        // the filter goes with the page's own report
        $this->get('/admin/products?need=photo')->assertSee('name="need" value="photo"', false)->assertSee('شيل الفلتر');
        $this->get('/admin/orders?due=late')->assertSee('name="due" value="late"', false)->assertSee('ميعاد التسليم عدّى');
        $this->get('/admin/products?need=nothing&need[]=x')->assertOk();
    }

    public function test_the_card_is_on_the_home_urgent_first_and_says_how_long(): void
    {
        $this->mess();
        $this->get('/admin')->assertOk()->assertSee('محتاج منك')->assertSeeInOrder([
            'طلبين جداد مستنيين ردّك', 'أقدم واحد مستني من ٣ أيام', 'ميعاد التسليم عدّى على طلب واحد', 'السعر لسه ماتحددش في طلب واحد', 'ميل واحد ماوصلش في آخر ٧ أيام', 'منتجين من غير سعر', 'منتجين من غير صورة', 'منتجين من غير تكلفة', 'اعرض الباقي',
        ]);
        $this->getJson('/admin/badge')->assertExactJson(['new' => 2, 'urgent' => 5, 'unfinished' => 0, 'notices' => 8]);
    }

    public function test_settings_that_show_on_the_store_and_the_mailer(): void
    {
        config(['mail.default' => 'log']);
        Setting::current()->update(['whatsapp' => '201000000000', 'instagram' => '']);
        $this->assertSame(['mail_off', 'whatsapp', 'instagram'], array_keys($this->alerts()));
        Setting::current()->update(['whatsapp' => '201012314240']);
        $this->assertSame(['mail_off', 'instagram'], array_keys($this->alerts())); // saving a setting counts again at once
        config(['mail.default' => 'smtp', 'mail.from.address' => 'hello@example.com']);
        Attention::forget();
        $this->assertArrayHasKey('mail_off', $this->alerts());
    }

    public function test_a_missing_one_can_wait_a_week_and_is_back_then_or_when_it_grows(): void
    {
        $this->product('a', ['cost' => null]);
        $this->product('b', ['cost' => null]);
        $this->post('/admin/alerts/product_cost/snooze')->assertRedirect('/admin')->assertSessionHas('status');
        $this->assertSame([], $this->alerts());
        $this->get('/admin')->assertSee('فيه تنبيه متأجّل')->assertDontSee('كله تمام'); // put off is not the same as fine

        $this->at('2026-12-21 12:59:00');
        Attention::forget();
        $this->assertSame([], $this->alerts());
        $this->at('2026-12-21 13:00:00');
        $this->assertSame(['product_cost' => 2], $this->alerts());

        $this->post('/admin/alerts/product_cost/snooze');
        $this->product('c', ['cost' => null]);
        $this->assertSame(['product_cost' => 3], $this->alerts());

        $this->post('/admin/alerts/product_cost/snooze');
        $this->assertSame([], $this->alerts());
        $this->post('/admin/alerts/show-all')->assertRedirect('/admin');
        $this->assertSame(['product_cost' => 3], $this->alerts());
    }

    public function test_an_urgent_one_cannot_be_hidden(): void
    {
        Order::factory()->create(['status' => 'new']);
        $this->post('/admin/alerts/orders_new/snooze')->assertRedirect('/admin')->assertSessionHas('error');
        $this->post('/admin/alerts/nothing/snooze')->assertSessionHas('error');
        $this->assertSame(['orders_new' => 1], $this->alerts());
        $this->get('/admin')->assertDontSee('أجّله أسبوع');
    }

    public function test_the_counts_are_kept_for_two_minutes(): void
    {
        $this->product('a', ['cost' => null]);
        $this->alerts();
        DB::table('products')->update(['cost' => 5]); // behind the models' back
        $this->assertSame(['product_cost' => 1], $this->alerts());
        $this->travel(121)->seconds();
        $this->assertSame([], $this->alerts());
    }

    public function test_a_check_that_fails_is_left_out_and_the_page_opens(): void
    {
        $this->product('a', ['cost' => null]);
        // not by dropping the table: on MariaDB that commits, and the next test finds this one's rows
        DB::connection()->beforeExecuting(fn (string $sql) => str_contains($sql, 'mail_logs') ? throw new \RuntimeException('no such table') : null);
        Attention::forget();
        $this->assertSame(['product_cost' => 1], $this->alerts());
        $this->get('/admin')->assertOk()->assertSee('منتج واحد من غير تكلفة');
    }

    public function test_the_cost_page_saves_only_what_was_typed(): void
    {
        $this->product('a', ['cost' => null, 'price' => 500, 'discount_percent' => 10]);
        $this->product('b', ['cost' => null]);
        $this->product('c', ['cost' => null]);
        $this->product('done', ['cost' => 70]);
        $order = Order::factory()->create(['status' => 'delivered']);
        $order->items()->create(['kind' => 'product', 'product_id' => 'a', 'name_snapshot' => 'أ', 'unit_price' => 450, 'qty' => 2, 'unit_cost' => null]);
        $order->items()->create(['kind' => 'product', 'product_id' => 'a', 'name_snapshot' => 'أ', 'unit_price' => 450, 'qty' => 1, 'unit_cost' => 33]);
        $before = DB::table('products')->orderBy('id')->get()->map(fn ($p) => array_diff_key((array) $p, ['cost' => 1]))->all();

        $this->get('/admin/costs')->assertOk()->assertSee('٣ منتجات من غير تكلفة')->assertSee('data-price="450"', false)->assertDontSee('costs[done]');
        $this->at('2026-12-14 15:00:00');
        $this->put('/admin/costs', ['costs' => ['a' => '١٢٠', 'b' => '0', 'c' => '', 'done' => '5', 'ghost' => '9'], 'q' => 'منتج'])
            ->assertRedirect('/admin/costs?q='.urlencode('منتج'))->assertSessionHas('status', 'اتحفظت تكلفة منتجين. فاضل منتج واحد من غير تكلفة.');

        $this->assertSame(['a' => 120, 'b' => 0, 'c' => null, 'done' => 70], Product::orderBy('id')->pluck('cost', 'id')->all());
        // the price, the state, even the time it was last changed: nothing else moved
        $this->assertEquals($before, DB::table('products')->orderBy('id')->get()->map(fn ($p) => array_diff_key((array) $p, ['cost' => 1]))->all());
        $this->assertSame([null, 33], OrderItem::orderBy('id')->pluck('unit_cost')->all()); // an old order keeps what it had
        $this->assertSame(['product_cost' => 1], $this->alerts()); // counted again at once
        $this->get('/admin/costs')->assertSee('قطعتين في طلبات قديمة');
    }

    public function test_a_guest_sees_and_changes_nothing(): void
    {
        $this->product('a', ['cost' => null]);
        auth()->logout();
        $this->get('/admin/costs')->assertRedirect('/admin/login?next='.rawurlencode('/admin/costs'));
        $this->put('/admin/costs', ['costs' => ['a' => '5']])->assertRedirect();
        $this->post('/admin/alerts/product_cost/snooze')->assertRedirect();
        $this->assertNull(Product::find('a')->cost);
        $this->assertNull(Setting::current()->fresh()->alerts);
    }

    public function test_the_cost_page_refuses_what_is_not_a_cost(): void
    {
        $this->product('a', ['cost' => null]);
        $this->product('b', ['cost' => null]);
        foreach (['-5', '12.5', 'abc', '100001'] as $bad) {
            $this->from('/admin/costs')->put('/admin/costs', ['costs' => ['a' => $bad, 'b' => '50']])->assertRedirect('/admin/costs')->assertSessionHasErrors('costs.a');
        }
        $this->get('/admin/costs')->assertSee('value="50"', false)->assertSee('التكلفة رقم صحيح'); // what was typed is still there
        $this->put('/admin/costs', ['costs' => ['a' => ' ']])->assertSessionHas('error');
        $this->put('/admin/costs')->assertSessionHas('error');
        $this->assertSame([null, null], Product::orderBy('id')->pluck('cost')->all());
    }

    public function test_the_cost_page_searches_filters_and_turns_pages(): void
    {
        $other = Category::factory()->create(['name_ar' => 'شنط']);
        for ($i = 1; $i <= 52; $i++) {
            $this->product('p-'.$i, ['cost' => null, 'sort' => $i]);
        }
        $this->product('bag', ['cost' => null, 'name_ar' => 'شنطة إيد', 'category_id' => $other->id]);
        $this->product('secret', ['cost' => null, 'visible' => false, 'name_ar' => 'مخفية']);
        $rows = fn (string $q) => substr_count($this->get('/admin/costs'.$q)->assertOk()->getContent(), 'data-cost-input');

        $this->assertSame([50, 3], [$rows(''), $rows('?page=2')]);
        $this->assertSame(3, $rows('?page=99')); // saving may have emptied the last page
        $this->assertSame([1, 1, 0], [$rows('?q='.urlencode('شنطه ايد')), $rows('?cat='.$other->id), $rows('?q=zzz')]);
        $this->assertSame(1, $rows('?hidden=1'));
        $this->get('/admin/costs')->assertSee('منتج واحد مخفي من غير تكلفة');
    }

    public function test_the_cost_of_a_product_may_be_zero_in_its_own_form_too(): void
    {
        $p = $this->product('a', ['cost' => 0]);
        $this->put('/admin/products/a', ['name_ar' => 'أ', 'name_en' => 'a', 'desc_ar' => 'و', 'desc_en' => 'd', 'category_id' => $p->category_id, 'price' => 500, 'lead_days' => 3, 'visible' => 1, 'cost' => '0'])->assertSessionHasNoErrors();
        $this->assertSame(0, $p->fresh()->cost);
    }
}
