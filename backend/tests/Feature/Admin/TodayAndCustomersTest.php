<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TodayAndCustomersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-11 12:00', 'Africa/Cairo'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-11 12:00', 'Africa/Cairo'));
        $this->actingAs(User::factory()->create());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @param array<int, array{0:?int,1:int}> $items [unit_price, qty] */
    private function order(string $code, array $over = [], array $items = [[500, 1]]): Order
    {
        $o = Order::factory()->create(array_merge(['code' => $code, 'created_at' => '2026-12-05 10:00:00'], $over));
        foreach ($items as [$price, $qty]) {
            $o->items()->create(['kind' => 'product', 'product_id' => null, 'name_snapshot' => 'بوكيه', 'unit_price' => $price, 'qty' => $qty]);
        }

        return $o;
    }

    private function fixtures(): void
    {
        $cairoMidnight = Carbon::parse('2026-12-10 22:30', 'UTC')->setTimezone('Africa/Cairo'); // 00:30 on the 11th in Cairo
        $this->order('FL-0001', ['created_at' => '2026-12-11 09:00:00', 'due_date' => '2026-12-10'], [[1000, 1]]);                       // overdue, new today
        $this->order('FL-0002', ['created_at' => $cairoMidnight, 'due_date' => '2026-12-14'], [[400, 2]]);                              // new just after Cairo midnight
        $this->order('FL-0003', ['status' => OrderStatus::Ready, 'due_date' => '2026-12-12'], [[600, 1]]);                              // ready, due tomorrow
        $this->order('FL-0004', ['status' => OrderStatus::Cancelled, 'created_at' => '2026-12-11 08:00:00', 'due_date' => '2026-12-12'], [[900, 1]]);
        $this->order('FL-0005', ['status' => OrderStatus::InProgress, 'price_pending' => true, 'due_date' => '2026-12-20'], [[null, 1]]); // price pending, not this week
        $this->order('FL-0006', ['status' => OrderStatus::Delivered, 'created_at' => '2026-11-20 10:00:00', 'due_date' => '2026-11-30'], [[700, 1]]); // last month
        $this->order('FL-0007', ['status' => OrderStatus::DepositPaid, 'due_date' => '2026-12-18', 'shipping_fee' => 100, 'discount' => 50], [[500, 1]]); // edge: today + 7
        $this->order('FL-0008', ['created_at' => '2026-11-30 23:30:00', 'status' => OrderStatus::InProgress, 'due_date' => '2026-12-19'], [[300, 1]]); // last Cairo month, not this week
    }

    public function test_today_cards(): void
    {
        $this->fixtures();

        $this->get('/admin')->assertOk()->assertViewHas('cards', [
            'new_today' => 2,
            'due_week' => 4,           // FL-0001 (overdue), 0002, 0003, 0007 (edge)
            'ready' => 1,              // FL-0003
            'month_sales' => 1000 + 800 + 600 + 550, // not cancelled, not price_pending, not last month
        ]);
    }

    public function test_cards_link_to_matching_order_filters(): void
    {
        $this->fixtures();
        $html = $this->get('/admin')->getContent();
        foreach (['created=today', 'due=week', 'status=ready', 'status=new', 'created=month'] as $q) {
            $this->assertStringContainsString('/admin/orders?'.$q, $html);
        }
        // The list behind each link shows exactly what the card counted.
        $this->assertSame(['FL-0001', 'FL-0002'], $this->codesAt('/admin/orders?created=today'));
        $this->assertSame(['FL-0001', 'FL-0002', 'FL-0003', 'FL-0007'], $this->codesAt('/admin/orders?due=week'));
        $this->assertSame(['FL-0003'], $this->codesAt('/admin/orders?status=ready'));
        $this->assertSame(['FL-0001', 'FL-0002'], $this->codesAt('/admin/orders?status=new'));
        $this->assertSame(['FL-0001', 'FL-0002', 'FL-0003', 'FL-0007'], $this->codesAt('/admin/orders?created=month&sort=due'));
    }

    private function codesAt(string $url): array
    {
        preg_match_all('/FL-\d{4}/', $this->get($url)->getContent(), $m);
        $codes = array_values(array_unique($m[0]));
        sort($codes);

        return $codes;
    }

    public function test_new_today_uses_cairo_midnight(): void
    {
        $this->order('FL-0001', ['created_at' => Carbon::parse('2026-12-10 22:30', 'UTC')->setTimezone('Africa/Cairo')]);
        $this->order('FL-0002', ['created_at' => Carbon::parse('2026-12-10 21:30', 'UTC')->setTimezone('Africa/Cairo')]); // 23:30 on the 10th

        $this->get('/admin')->assertViewHas('cards', fn ($c) => $c['new_today'] === 1);
    }

    public function test_upcoming_excludes_delivered_and_cancelled_sorted_by_due(): void
    {
        $this->fixtures();

        $this->get('/admin')->assertViewHas('upcoming', fn ($u) => $u->pluck('code')->all() === ['FL-0001', 'FL-0003', 'FL-0002', 'FL-0007', 'FL-0008', 'FL-0005']);
    }

    public function test_upcoming_is_capped_at_20(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            $this->order('FL-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), ['due_date' => '2027-01-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT)]);
        }
        $this->get('/admin')->assertViewHas('upcoming', fn ($u) => $u->count() === 20 && $u->first()->code === 'FL-0001');
    }

    public function test_badge_counts_new_orders_and_urgent_alerts(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'no-reply@floreahandmade.com']);
        Setting::current()->update(['whatsapp' => '201012314240']);
        $this->fixtures();
        // urgent: the new orders, the late one and the one with no price
        $this->getJson('/admin/badge')->assertOk()->assertExactJson(['new' => 2, 'urgent' => 3, 'unfinished' => 0, 'notices' => 8]);
    }

    public function test_badge_requires_login(): void
    {
        auth()->logout();
        $this->getJson('/admin/badge')->assertStatus(401);
    }

    public function test_customers_grouped_by_phone(): void
    {
        $a = $this->order('FL-0001', ['customer_name' => 'سلمى', 'phone' => '01012345678', 'created_at' => '2026-12-01 10:00:00']);
        $b = $this->order('FL-0002', ['customer_name' => 'سلمى علي', 'phone' => '01012345678', 'created_at' => '2026-12-08 10:00:00']);
        $c = $this->order('FL-0003', ['customer_name' => 'منى حسن', 'phone' => '01111111111', 'created_at' => '2026-12-09 10:00:00']);
        $a->payments()->create(['amount' => 300, 'kind' => 'deposit', 'method' => 'كاش', 'paid_at' => '2026-12-01']);
        $b->payments()->create(['amount' => 500, 'kind' => 'balance', 'method' => 'كاش', 'paid_at' => '2026-12-08']);
        $b->payments()->create(['amount' => 100, 'kind' => 'refund', 'method' => 'كاش', 'paid_at' => '2026-12-09']);

        $res = $this->get('/admin/customers')->assertOk();
        $rows = $res->viewData('customers');
        $this->assertCount(2, $rows);
        // Newest order first.
        $this->assertSame(['01111111111', '01012345678'], collect($rows->items())->pluck('phone')->all());
        $salma = collect($rows->items())->firstWhere('phone', '01012345678');
        $this->assertSame(['سلمى علي', 2, 700], [$salma->name, (int) $salma->orders_count, (int) $salma->paid]);
        $res->assertSee('سلمى علي')->assertDontSee('>سلمى<', false);

        $this->get('/admin/customers?q='.urlencode('+20 111 111 1111'))->assertSee('منى حسن')->assertDontSee('سلمى علي');
        $this->get('/admin/customers?q='.urlencode('سلمى'))->assertSee('سلمى علي')->assertDontSee('منى حسن');
    }

    public function test_customer_page_lists_orders(): void
    {
        $this->order('FL-0001', ['phone' => '01012345678']);
        $this->order('FL-0002', ['phone' => '01111111111']);
        $this->order('FL-0003', ['phone' => '01012345678']);

        $this->get('/admin/customers/01012345678')->assertOk()->assertSee('FL-0001')->assertSee('FL-0003')->assertDontSee('FL-0002');
        $this->get('/admin/customers/01999999999')->assertNotFound();
        $this->get('/admin/customers/abc')->assertNotFound();
    }

    public function test_empty_today_shows_friendly_state(): void
    {
        $this->get('/admin')->assertOk()->assertSee('لسه مفيش طلبات')->assertSee('/admin/orders/create', false);
    }

    public function test_empty_customers_shows_friendly_state(): void
    {
        $this->get('/admin/customers')->assertOk()->assertSee('/admin/orders/create', false);
    }

    public function test_guests_are_redirected(): void
    {
        auth()->logout();
        $this->get('/admin')->assertRedirect();
        $this->get('/admin/customers')->assertRedirect();
        $this->get('/admin/customers/01012345678')->assertRedirect();
    }
}
