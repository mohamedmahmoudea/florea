<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrdersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function order(string $code, array $over = [], array $items = [[550, 2]]): Order
    {
        $o = Order::factory()->create(array_merge(['code' => $code], $over));
        foreach ($items as [$price, $qty]) {
            $o->items()->create([
                'kind' => 'product', 'product_id' => null, 'name_snapshot' => 'بوكيه توليب',
                'unit_price' => $price, 'qty' => $qty, 'colors' => 'وردي وكريمي', 'card_text' => 'كل سنة وإنتي طيبة',
            ]);
        }

        return $o;
    }

    public function test_guest_redirected(): void
    {
        $this->get('/admin/orders')->assertRedirect('/admin/login?next=%2Fadmin%2Forders');
        $this->get('/admin/orders/1')->assertRedirect();
        $this->get('/admin/orders/1/items/1/photo')->assertRedirect();
        $this->post('/admin/orders/1/status', ['status' => 'ready'])->assertRedirect();
    }

    public function test_search_by_code_name_and_any_phone_format(): void
    {
        $this->order('FL-0001', ['customer_name' => 'منى حسن', 'phone' => '01111111111']);
        $this->order('FL-0002', ['customer_name' => 'سلمى علي', 'phone' => '01012345678']);
        $this->order('FL-0003', ['customer_name' => 'نورا سمير', 'phone' => '01222222222']);
        $this->actingAs($this->admin);

        foreach (['FL-0002', 'سلمى', '+20 101 234 5678', '٠١٠١٢٣٤٥٦٧٨', '0101-234-5678', '5678'] as $q) {
            $html = $this->get('/admin/orders?q='.urlencode($q))->assertOk()->getContent();
            $this->assertStringContainsString('FL-0002', $html, $q);
            $this->assertStringNotContainsString('FL-0001', $html, $q);
            $this->assertStringNotContainsString('FL-0003', $html, $q);
        }
        $this->get('/admin/orders?q=zzz')->assertOk()->assertDontSee('FL-0002')->assertSee('مفيش طلبات');
    }

    public function test_filters_and_sort(): void
    {
        $this->order('FL-0001', ['due_date' => '2026-12-30', 'status' => OrderStatus::New, 'source' => OrderSource::Whatsapp]);
        $this->order('FL-0002', ['due_date' => '2026-12-20', 'status' => OrderStatus::New, 'source' => OrderSource::Site]);
        $this->order('FL-0003', ['due_date' => '2026-12-25', 'status' => OrderStatus::Ready, 'source' => OrderSource::Whatsapp]);
        $this->actingAs($this->admin);

        $html = $this->get('/admin/orders?status=new&source=whatsapp')->assertOk()->getContent();
        $this->assertStringContainsString('FL-0001', $html);
        $this->assertStringNotContainsString('FL-0002', $html);
        $this->assertStringNotContainsString('FL-0003', $html);

        $due = $this->get('/admin/orders?sort=due')->getContent();
        $this->assertTrue(strpos($due, 'FL-0002') < strpos($due, 'FL-0003') && strpos($due, 'FL-0003') < strpos($due, 'FL-0001'));

        $new = $this->get('/admin/orders?sort=new')->getContent();
        $this->assertTrue(strpos($new, 'FL-0003') < strpos($new, 'FL-0002') && strpos($new, 'FL-0002') < strpos($new, 'FL-0001'));

        // Unknown filter values are ignored, never an error.
        $this->get('/admin/orders?status=flying&source=x&sort=zzz')->assertOk()->assertSee('FL-0001');
    }

    public function test_dashboard_link_filters_agree_with_the_cards(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-11 12:00', 'Africa/Cairo'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-11 12:00', 'Africa/Cairo'));
        $this->order('FL-0001', ['due_date' => '2026-12-10']);                                     // overdue: in
        $this->order('FL-0002', ['due_date' => '2026-12-18', 'status' => OrderStatus::Ready]);     // edge +7: in
        $this->order('FL-0003', ['due_date' => '2026-12-19']);                                     // out
        $this->order('FL-0004', ['due_date' => '2026-12-12', 'status' => OrderStatus::Delivered]); // out
        $this->order('FL-0005', ['due_date' => '2026-12-12', 'status' => OrderStatus::Cancelled]); // out
        $this->actingAs($this->admin);

        $html = $this->get('/admin/orders?due=week')->assertOk()->getContent();
        $this->assertStringContainsString('FL-0001', $html);
        $this->assertStringContainsString('FL-0002', $html);
        foreach (['FL-0003', 'FL-0004', 'FL-0005'] as $c) {
            $this->assertStringNotContainsString($c, $html);
        }
    }

    public function test_show_has_money_whatsapp_and_pending_label(): void
    {
        $o = $this->order('FL-0001', ['customer_name' => 'سلمى علي', 'phone' => '01012345678', 'shipping_fee' => 120, 'deposit_due' => 300]);
        $this->actingAs($this->admin);

        $this->get('/admin/orders/'.$o->id)->assertOk()
            ->assertSee('١٬٢٢٠ ج.م')
            ->assertSee('https://wa.me/201012345678?text=', false)
            ->assertSee(rawurlencode('أهلاً سلمى، بخصوص طلبك FL-0001 من فلوريا: حالته دلوقتي «جديد».'), false)
            ->assertSee('كل سنة وإنتي طيبة')
            ->assertSee('وردي وكريمي')
            ->assertSee('العربون اتدفع');   // next-status button

        $p = $this->order('FL-0002', ['price_pending' => true], [[null, 1]]);
        $this->get('/admin/orders/'.$p->id)->assertOk()->assertSee('السعر لسه هيتحدد');
    }

    public function test_next_status_button_and_any_status(): void
    {
        $o = $this->order('FL-0001');
        $this->actingAs($this->admin);

        $this->post('/admin/orders/'.$o->id.'/status', ['status' => 'deposit_paid'])->assertRedirect();
        $this->assertSame(OrderStatus::DepositPaid, $o->fresh()->status);
        $this->assertDatabaseHas('order_events', ['order_id' => $o->id, 'status' => 'deposit_paid', 'user_id' => $this->admin->id]);

        $this->postJson('/admin/orders/'.$o->id.'/status', ['status' => 'cancelled', 'note' => 'العميلة غيّرت رأيها'])->assertOk();
        $this->assertSame(OrderStatus::Cancelled, $o->fresh()->status);
        $this->assertDatabaseHas('order_events', ['order_id' => $o->id, 'status' => 'cancelled', 'note' => 'العميلة غيّرت رأيها']);

        $this->postJson('/admin/orders/'.$o->id.'/status', ['status' => 'flying'])->assertStatus(422)->assertJsonValidationErrors('status');
        $this->assertSame(OrderStatus::Cancelled, $o->fresh()->status);
    }

    public function test_payment_form_records_and_auto_advances(): void
    {
        $o = $this->order('FL-0001', ['deposit_due' => 295]);
        $this->actingAs($this->admin);

        $this->postJson('/admin/orders/'.$o->id.'/payments', ['amount' => 295, 'kind' => 'deposit', 'method' => 'فودافون كاش'])->assertOk();
        $this->assertSame(OrderStatus::DepositPaid, $o->fresh()->status);
        $this->assertDatabaseHas('payments', ['order_id' => $o->id, 'amount' => 295, 'method' => 'فودافون كاش', 'user_id' => $this->admin->id]);
        $this->get('/admin/orders/'.$o->id)->assertSee('فودافون كاش')->assertSee('٢٩٥ ج.م');
    }

    public function test_payment_amount_must_be_positive(): void
    {
        $o = $this->order('FL-0001');
        $this->actingAs($this->admin);

        $this->postJson('/admin/orders/'.$o->id.'/payments', ['amount' => 0, 'kind' => 'deposit', 'method' => 'كاش'])
            ->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->post('/admin/orders/'.$o->id.'/payments', ['amount' => 0, 'kind' => 'deposit', 'method' => 'كاش'])
            ->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_photo_streams_only_for_own_item(): void
    {
        Storage::fake('local');
        UploadedFile::fake()->image('a.jpg', 20, 20)->storeAs('order-photos/pending', 'abc.jpg', 'local');
        $a = $this->order('FL-0001');
        $b = $this->order('FL-0002');
        $item = $a->items()->first();
        $item->update(['photo_path' => 'pending/abc.jpg']);
        $other = $b->items()->first();
        $this->actingAs($this->admin);

        $res = $this->get("/admin/orders/{$a->id}/items/{$item->id}/photo")->assertOk();
        $this->assertStringStartsWith('image/', $res->headers->get('Content-Type'));
        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));

        $this->get("/admin/orders/{$b->id}/items/{$item->id}/photo")->assertNotFound();
        $this->get("/admin/orders/{$b->id}/items/{$other->id}/photo")->assertNotFound(); // no photo
    }

    public function test_empty_state_has_next_step(): void
    {
        $this->actingAs($this->admin)->get('/admin/orders')->assertOk()
            ->assertSee('سجّل طلب جه على واتساب')->assertSee('/admin/orders/create', false);
    }

    public function test_rush_badge_and_pagination(): void
    {
        $this->order('FL-0001', ['rush' => true]);
        $this->actingAs($this->admin)->get('/admin/orders')->assertSee('مستعجل');
        for ($i = 2; $i <= 32; $i++) {
            $this->order('FL-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), ['due_date' => '2027-01-'.str_pad((string) ($i - 1), 2, '0', STR_PAD_LEFT)]);
        }
        $this->get('/admin/orders?sort=due&page=2')->assertOk()->assertSee('FL-0032')->assertDontSee('FL-0002');
    }

    public function test_admin_changes_an_items_colours(): void
    {
        $o = $this->order('FL-0001');
        $item = $o->items()->first();
        $url = "/admin/orders/{$o->id}/items/{$item->id}";
        $this->actingAs($this->admin);

        $this->patchJson($url, ['colors' => '  أبيض بدل أسود  ', 'qty' => 2])->assertOk();
        $this->assertSame('أبيض بدل أسود', $item->fresh()->colors);
        $this->assertStringContainsString('من «وردي وكريمي» لـ «أبيض بدل أسود»', $o->events()->sole()->note);
        $this->get("/admin/orders/{$o->id}")->assertOk()->assertSee('أبيض بدل أسود')->assertSee('عدّل الألوان والسعر والكمية والتكلفة');

        $this->patchJson($url, ['colors' => ''])->assertOk();
        $this->assertNull($item->fresh()->colors);
        $this->patchJson($url, ['colors' => str_repeat('ا', 256)])->assertStatus(422);
    }

    public function test_builder_colours_are_kept_until_changed(): void
    {
        $o = $this->order('FL-0001');
        $item = $o->items()->first();
        $item->update(['colors' => null, 'spec' => ['type' => '', 'colors' => ['أسود', 'روز'], 'occ' => 'عيد ميلاد']]);
        $url = "/admin/orders/{$o->id}/items/{$item->id}";
        $this->actingAs($this->admin);

        // saving the form without touching the prefilled colours changes nothing
        $this->patchJson($url, ['colors' => 'أسود، روز', 'qty' => 3])->assertOk();
        $this->assertNull($item->fresh()->colors);
        $this->assertSame(['أسود', 'روز'], $item->fresh()->spec['colors']);
        $this->assertSame(0, $o->events()->where('note', 'like', '%ألوان%')->count());

        $this->patchJson($url, ['colors' => 'أبيض'])->assertOk();
        $this->assertSame('أبيض', $item->fresh()->colors);
        $this->assertSame([], $item->fresh()->spec['colors']);
        $this->assertSame('عيد ميلاد', $item->fresh()->spec['occ']);
        $this->get("/admin/orders/{$o->id}")->assertOk()->assertDontSee('أسود، روز</p>', false);
    }

    public function test_printable_invoice(): void
    {
        $o = $this->order('FL-0007', ['notes' => 'سر داخلي']);
        $o->items()->update(['unit_cost' => 137]);
        $url = "/admin/orders/{$o->id}/invoice/print";

        $this->get($url)->assertRedirect();
        $this->actingAs($this->admin);
        $this->get("/admin/orders/{$o->id}")->assertOk()->assertSee('طباعة الفاتورة')->assertSee($url)->assertSee('فاتورة PDF');
        $this->get($url)->assertOk()->assertSee('FL-0007')->assertSee('بوكيه توليب')->assertSee('الألوان: وردي وكريمي')
            ->assertSee('رجوع للطلب')->assertSee('window.print()', false)->assertDontSee('سر داخلي')->assertDontSee('137');
        $this->get('/admin/orders/999/invoice/print')->assertNotFound();
    }
}
