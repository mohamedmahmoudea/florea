<?php

namespace Tests\Feature\Admin;

use App\Mail\OrderMail;
use App\Models\Customer;
use App\Models\DeletedOrder;
use App\Models\MonthlyRedemption;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Payment;
use App\Models\StaffNotice;
use App\Models\User;
use App\Reports\CustomersReport;
use App\Reports\DeliveryReport;
use App\Reports\MonthsReport;
use App\Reports\OrdersReport;
use App\Reports\Period;
use App\Support\OrderFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** «تم التحصيل» after «اتسلّم», «مرتجع» after either of them, and deleting an order at any step: the same three as in the sister shops. */
class OrderCollectReturnDeleteTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['name' => 'صاحب المتجر', 'email' => 'owner@example.com']);
        $this->actingAs($this->owner);
    }

    /** 550 × 2 + 80 shipping = 1180, and 500 of it came in as a deposit. */
    private function order(string $status, array $over = [], int $paid = 500): Order
    {
        $o = Order::factory()->create($over + ['code' => 'FL-'.str_pad((string) (Order::max('id') + 1), 4, '0', STR_PAD_LEFT), 'customer_name' => 'منى حسن', 'phone' => '01012345678', 'status' => $status, 'shipping_fee' => 80]);
        $o->items()->create(['kind' => 'product', 'product_id' => null, 'name_snapshot' => 'بوكيه توليب', 'unit_price' => 550, 'qty' => 2]);
        if ($paid) {
            Payment::create(['order_id' => $o->id, 'amount' => $paid, 'kind' => 'deposit', 'method' => 'فودافون كاش', 'paid_at' => now()->toDateString()]);
        }

        return $o;
    }

    private function move(Order $o, string $to): Order
    {
        $this->post('/admin/orders/'.$o->id.'/status', ['status' => $to])->assertSessionHasNoErrors()->assertRedirect('/admin/orders/'.$o->id);

        return Order::withMoney()->findOrFail($o->id);
    }

    private function sales(): array
    {
        $q = Order::query()->withMoney();
        OrderFilters::monthSales($q);

        return $q->pluck('code')->all();
    }

    public function test_collecting_records_what_was_left_and_the_order_is_still_a_sale(): void
    {
        $o = $this->order('delivered');
        $this->get('/admin/orders/'.$o->id)->assertOk()->assertSee('انقله لـ «تم التحصيل»')->assertSee('هيتسجّل دفعة لوحده');
        $this->assertCount(1, DeliveryReport::query()->get());

        $o = $this->move($o, 'collected');
        $this->assertSame(['collected', 1180, 0], [$o->status->value, (int) $o->paid, $o->balance()]);
        $p = Payment::where('by_collect', true)->sole();
        $this->assertSame([680, 'balance', 'شركة الشحن', $this->owner->id], [$p->amount, $p->kind, $p->method, $p->user_id]);
        $this->assertStringContainsString('اتسجّل باقي المبلغ', OrderEvent::where('status', 'collected')->sole()->note);
        $this->assertSame([$o->code], $this->sales());
        $this->assertCount(0, DeliveryReport::query()->get()); // nothing left to bring back
        $this->get('/admin/orders/'.$o->id)->assertOk()->assertDontSee('انقله لـ')->assertSee('مرتجع');
        // the same step twice records it once
        $this->move($o, 'collected');
        $this->assertSame(1, Payment::where('by_collect', true)->count());
    }

    public function test_stepping_back_takes_away_only_what_collecting_recorded(): void
    {
        $o = $this->move($this->move($this->order('delivered'), 'collected'), 'delivered');
        $this->assertSame([500, 680], [(int) $o->paid, $o->balance()]);
        $this->assertStringContainsString('اتشال باقي المبلغ', OrderEvent::where('status', 'delivered')->sole()->note);

        // «مرتجع» marked by mistake after collecting, then put right: the money is still to come
        $slip = $this->move($this->move($this->move($this->order('delivered'), 'collected'), 'returned'), 'delivered');
        $this->assertSame([500, 680], [(int) $slip->paid, $slip->balance()]);

        $full = $this->order('delivered', paid: 1180);
        $this->move($full, 'collected');
        $this->assertSame(1180, (int) $this->move($full, 'delivered')->paid);
    }

    public function test_an_order_without_a_price_is_not_collected(): void
    {
        $o = $this->order('delivered', ['price_pending' => true]);
        $this->postJson('/admin/orders/'.$o->id.'/status', ['status' => 'collected'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertSame('delivered', $o->fresh()->status->value);
        $this->assertSame(0, Payment::where('by_collect', true)->count());
    }

    public function test_a_return_after_delivery_or_after_collecting_leaves_the_sales_and_keeps_the_money(): void
    {
        foreach (['shipped', 'delivered', 'collected'] as $from) {
            $this->get('/admin/orders/'.$this->order($from)->id)->assertOk()->assertSee('value="returned">', false);
        }
        foreach (['new', 'in_progress', 'ready', 'cancelled'] as $from) {
            $this->get('/admin/orders/'.$this->order($from)->id)->assertOk()->assertDontSee('<button type="submit" class="btn btn--danger btn--block">مرتجع</button>', false);
        }
        Order::query()->delete();

        $o = $this->move($this->move($this->order('delivered'), 'collected'), 'returned');
        $this->assertSame(['returned', 1180], [$o->status->value, (int) $o->paid]);
        $this->assertSame([], $this->sales());
        $this->get('/admin/orders/'.$o->id)->assertOk()->assertSee('انقله لـ «المرتجع وصل»')->assertSee('سجّلهم «استرجاع»');

        $month = Period::of('month');
        $f = collect(OrdersReport::make($month, [])->figures)->pluck('value', 'label');
        $this->assertSame([0, 0, 0], [$f['المبيعات'], $f['الملغي'], $f['الباقي على العملاء']]);
        $this->assertStringContainsString('والمرتجع 1', collect(OrdersReport::make($month, [])->figures)->firstWhere('label', 'الملغي')['hint']);
        $this->assertSame(1, collect(MonthsReport::make(Period::of('month'))->figures)->firstWhere('label', 'ملغي ومرتجع')['value']);

        $this->move($o, 'return_received');
        $this->assertSame([], $this->sales());
        $this->post('/admin/orders/'.$o->id.'/payments', ['amount' => 1180, 'kind' => 'refund', 'method' => 'كاش'])->assertSessionHasNoErrors();
        $this->assertSame(0, (int) Order::withMoney()->find($o->id)->paid);
    }

    public function test_a_return_rings_and_is_mailed_to_the_owner_but_not_to_the_customer(): void
    {
        config(['mail.default' => 'smtp']);
        Mail::fake();
        $this->putJson('/admin/mails/admin_cancelled', ['on' => true])->assertOk();
        $o = $this->order('collected', ['email' => 'mona@example.com']);
        $this->move($o, 'returned');
        $this->assertSame(1, StaffNotice::where('type', 'returned')->count());
        Mail::assertSentCount(1);
        Mail::assertSent(OrderMail::class, fn (OrderMail $m) => $m->hasTo('owner@example.com') && str_contains($m->envelope()->subject, 'رجع') && str_contains($m->render(), 'رجع لشركة الشحن'));
    }

    public function test_the_customer_sees_delivered_not_collected_and_sees_the_return(): void
    {
        $o = $this->order('shipped');
        $this->move($o, 'delivered');
        $this->move($o, 'collected');
        $track = fn () => $this->postJson('/api/track', ['code' => $o->code, 'phone' => $o->phone])->assertOk();
        $r = $track()->assertJsonPath('status', 'delivered')->assertJsonPath('status_label', 'اتسلّم');
        $this->assertSame(['delivered'], array_column($r->json('events'), 'status'));
        $this->get('/admin/orders/'.$o->id)->assertDontSee(rawurlencode('تم التحصيل'));

        $this->move($o, 'returned');
        $track()->assertJsonPath('status', 'returned')->assertJsonPath('events.1.status', 'returned');
    }

    public function test_an_order_is_deleted_at_any_step_and_leaves_one_line(): void
    {
        foreach (['new', 'deposit_paid', 'in_progress', 'ready', 'shipped', 'delivered', 'collected', 'returned', 'return_received', 'cancelled'] as $i => $status) {
            $o = $this->order($status);
            $this->get('/admin/orders/'.$o->id)->assertOk()->assertSee('حذف الطلب')->assertSee('الطلب ده داخل منه');
            $this->deleteJson('/admin/orders/'.$o->id, ['reason' => $i ? '' : 'طلب متكرر'])->assertOk()->assertJsonPath('redirect', url('/admin/orders'));
            $this->assertNull(Order::find($o->id), $status);
        }
        $this->assertSame([0, 0, 0], [Payment::count(), OrderEvent::count(), DB::table('order_items')->count()]);
        $this->assertSame([], $this->sales());
        $this->assertSame(10, DeletedOrder::count());
        $line = DeletedOrder::orderBy('id')->first();
        $this->assertSame(['منى حسن', 1180, 500, 'طلب متكرر', $this->owner->id, 'بوكيه توليب'], [$line->customer_name, $line->total, $line->paid, $line->reason, $line->user_id, $line->items[0]['name']]);
        $this->get('/admin/orders/deleted')->assertOk()->assertSee('طلب متكرر')->assertSee('من غير سبب')->assertSee('صاحب المتجر');
        $this->get('/admin/orders')->assertOk()->assertSee('المحذوفة');
    }

    public function test_deleting_clears_its_bell_line_its_photo_and_gives_the_month_s_code_back(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('order-photos/a.jpg', 'x');
        Storage::disk('local')->put('order-photos/b.jpg', 'x');
        $customer = Customer::create(['name' => 'منى حسن', 'phone' => '01012345678', 'password' => 'ward-1234']);
        $o = $this->order('delivered', ['customer_id' => $customer->id, 'monthly_discount' => 50, 'monthly_code' => 'DECEMBER', 'monthly_month' => '2026-12']);
        $o->items()->update(['photo_path' => 'a.jpg']);
        $this->order('new')->items()->update(['photo_path' => 'b.jpg']);
        DB::table('monthly_redemptions')->insert(['customer_id' => $customer->id, 'month' => '2026-12', 'order_id' => $o->id, 'amount' => 50]);
        $this->move($o, 'returned');
        $bell = fn () => StaffNotice::where('subject', 'order:'.$o->id)->count();
        $this->assertSame([2, 1], [$bell(), MonthlyRedemption::count()]); // a return does not give the code back, like the sister shop

        $this->deleteJson('/admin/orders/'.$o->id)->assertOk();
        $this->assertSame([0, 0], [$bell(), MonthlyRedemption::count()]);
        Storage::disk('local')->assertMissing('order-photos/a.jpg');
        Storage::disk('local')->assertExists('order-photos/b.jpg');
    }

    public function test_the_deleted_page_and_deleting_need_the_dashboard_s_login_and_the_page_starts_empty(): void
    {
        $this->get('/admin/orders/deleted')->assertOk()->assertSee('مفيش طلبات محذوفة.');
        $o = $this->order('new');
        auth('web')->logout();
        $this->deleteJson('/admin/orders/'.$o->id)->assertUnauthorized();
        $this->get('/admin/orders/deleted')->assertRedirect();
        $this->assertNotNull(Order::find($o->id));
    }

    public function test_a_deleted_order_leaves_the_customers_report_too(): void
    {
        $o = $this->order('collected');
        $rows = fn () => collect(CustomersReport::make(Period::of('month'), [])->sections[0]->rows)->count();
        $this->assertSame(1, $rows());
        $this->deleteJson('/admin/orders/'.$o->id)->assertOk();
        $this->assertSame(0, $rows());
    }
}
