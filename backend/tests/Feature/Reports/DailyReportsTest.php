<?php

namespace Tests\Feature\Reports;

use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Reports\CancelledReport;
use App\Reports\DeliveryReport;
use App\Reports\Kit\Report;
use App\Reports\MonthsReport;
use App\Reports\OrdersReport;
use App\Reports\Period;
use App\Reports\PrepareReport;
use App\Reports\ProfitFigures;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The owner's daily, monthly and yearly sheets, and the paper they are printed on. */
class DailyReportsTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-14 12:00:00');
        CarbonImmutable::setTestNow('2026-12-14 12:00:00');
        Product::factory()->create(['id' => 'tulip', 'name_ar' => 'بوكيه توليب', 'price' => 300, 'cost' => 100]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function sold(string $at, string $status, ?int $price = 300, int $qty = 1, array $order = [], ?int $cost = 100, array $item = [], int $paid = 0): Order
    {
        $o = Order::factory()->create($order + ['code' => 'FL-'.str_pad((string) ++$this->n, 4, '0', STR_PAD_LEFT), 'status' => $status, 'created_at' => $at, 'updated_at' => $at, 'due_date' => '2026-12-20', 'price_pending' => $price === null]);
        $o->items()->create($item + ['kind' => 'product', 'product_id' => 'tulip', 'name_snapshot' => 'بوكيه توليب', 'unit_price' => $price, 'unit_cost' => $cost, 'qty' => $qty, 'colors' => 'وردي']);
        if ($paid) {
            Payment::create(['order_id' => $o->id, 'amount' => $paid, 'kind' => 'deposit', 'method' => 'كاش', 'paid_at' => $at]);
        }

        return $o;
    }

    private function event(Order $o, string $status, string $at, ?string $note = null): void
    {
        OrderEvent::create(['order_id' => $o->id, 'status' => $status, 'at' => $at, 'note' => $note]);
    }

    /** @return list<array<string, mixed>> */
    private static function rows(Report $r, int $section = 0): array
    {
        return collect($r->sections[$section]->rows)->values()->all();
    }

    /** @return array<string, mixed> */
    private static function figures(Report $r): array
    {
        return array_column($r->figures, 'value', 'label');
    }

    public function test_the_same_piece_of_several_orders_is_one_row_to_prepare(): void
    {
        $this->sold('2026-12-01', 'new', qty: 2, order: ['due_date' => '2026-12-18']);
        $this->sold('2026-12-02', 'deposit_paid', qty: 3, order: ['due_date' => '2026-12-16']);
        $this->sold('2026-12-02', 'in_progress', item: ['colors' => null, 'spec' => ['colors' => ['أبيض', 'ذهبي']]]);
        foreach (['ready', 'shipped', 'delivered', 'cancelled'] as $status) {
            $this->sold('2026-12-03', $status, qty: 9);
        }

        $report = PrepareReport::make();
        $rows = array_column(self::rows($report), null, 'colors');
        $this->assertSame(['وردي', 'أبيض، ذهبي'], array_keys($rows));
        $this->assertSame([5, 3, 2, 'FL-0002، FL-0001', '2026-12-16'], [$rows['وردي']['qty'], $rows['وردي']['sure'], $rows['وردي']['waiting'], $rows['وردي']['codes'], $rows['وردي']['due']->toDateString()]);
        $this->assertSame(['طلبات لسه ماجهزتش' => 3, 'قطع مطلوبة' => 6, 'منها مؤكد' => 4, 'طلبات مستعجلة' => 0, 'ميعادها عدّى' => 0], self::figures($report));
    }

    public function test_what_is_due_comes_rush_first_then_the_nearest_day(): void
    {
        $this->sold('2026-12-01', 'deposit_paid', order: ['due_date' => '2026-12-12']);
        $this->sold('2026-12-01', 'new', order: ['due_date' => '2026-12-19', 'rush' => true, 'wanted_date' => '2026-12-15'], item: ['product_id' => null, 'kind' => 'custom', 'name_snapshot' => 'هدية مخصوصة: برواز', 'card_text' => 'كل سنة وإنتي طيبة', 'photo_path' => 'pending/x.jpg']);
        $this->sold('2026-12-01', 'in_progress', order: ['due_date' => '2026-12-14']);

        $report = PrepareReport::make();
        $dates = self::rows($report, 1);
        $this->assertSame(['FL-0002', 'FL-0001', 'FL-0003'], array_column($dates, 'code'));
        $this->assertSame('هدية مخصوصة: برواز (وردي) - كارت: «كل سنة وإنتي طيبة» - معاه صورة', $dates[0]['items']);
        $this->assertSame(['مستعجل', null], array_column(self::rows($report), 'rush'));
        $this->assertSame([1, 1], [self::figures($report)['طلبات مستعجلة'], self::figures($report)['ميعادها عدّى']]); // today itself is not late
    }

    public function test_the_delivery_sheet_asks_for_what_is_left_after_all_the_payments(): void
    {
        $this->sold('2026-12-01', 'shipped', 400);
        $this->sold('2026-12-01', 'ready', 300, order: ['shipping_fee' => 50, 'discount' => 20], paid: 100);
        $this->sold('2026-12-01', 'delivered', 500, paid: 200);
        $this->sold('2026-12-01', 'delivered', 600, paid: 600); // done with
        $this->sold('2026-12-01', 'new', 700);
        $this->sold('2026-12-01', 'shipped', 100, paid: 150); // paid too much: nothing to collect
        $this->sold('2026-12-01', 'ready', null);

        $report = DeliveryReport::make();
        $this->assertSame(['FL-0002' => 230, 'FL-0007' => null, 'FL-0001' => 400, 'FL-0006' => 0, 'FL-0003' => 300], array_column(self::rows($report), 'due', 'code'));
        $this->assertSame(['هيتشحن' => 230, 'في الطريق' => 400, 'اتسلم ولسه متحصّلش' => 300], self::figures($report));
        $this->assertStringContainsString('السعر لسه ماتحددش في طلب واحد', implode(' ', $report->notes));

        // the same money as «الباقي» of the orders report, for the same orders
        $left = array_column(self::rows(OrdersReport::make(Period::of('month'), [])), 'remaining', 'code');
        foreach (self::rows($report) as $r) {
            $this->assertSame($left[$r['code']], $r['due'], $r['code']);
        }
    }

    public function test_the_cancelled_say_when_and_why_and_what_is_still_held(): void
    {
        $o = $this->sold('2026-12-01', 'cancelled', 300, paid: 150);
        $this->event($o, 'cancelled', '2026-12-02 10:00', 'اتلغى بالغلط');
        $this->event($o, 'new', '2026-12-03 10:00');
        $this->event($o, 'cancelled', '2026-12-04 10:00', 'العميلة غيّرت رأيها');
        $this->event($o, 'cancelled', '2026-12-06 10:00', 'اتغيّرت ألوان');
        Payment::create(['order_id' => $o->id, 'amount' => 50, 'kind' => 'refund', 'method' => 'كاش', 'paid_at' => '2026-12-05']);
        $this->sold('2026-12-02', 'cancelled', null);
        $this->sold('2026-12-02', 'delivered');
        $this->sold('2026-12-02', 'collected');
        $this->sold('2026-11-02', 'cancelled');
        $back = $this->sold('2026-12-03', 'returned', 200, paid: 200);
        $this->event($back, 'collected', '2026-12-08 10:00');
        $this->event($back, 'returned', '2026-12-09 10:00', 'العميلة رجّعته');
        $this->sold('2026-12-03', 'return_received', 100);

        $report = CancelledReport::make(Period::of('month'));
        $this->assertSame(['ملغي' => 2, 'مرتجع' => 2, 'نسبتهم من الطلبات' => 66.7, 'قيمتهم' => 600, 'مدفوع ولسه مارجعش' => 300], self::figures($report));
        $rows = array_column(self::rows($report), null, 'code');
        $this->assertSame(['العميلة غيّرت رأيها', '2026-12-04', 100], [$rows['FL-0001']['why'], $rows['FL-0001']['at']->toDateString(), $rows['FL-0001']['paid']]);
        $this->assertSame([null, null], [$rows['FL-0002']['total'], $rows['FL-0002']['at']]);
        $this->assertSame(['مرتجع لشركة الشحن', 'العميلة رجّعته', '2026-12-09'], [$rows[$back->code]['status'], $rows[$back->code]['why'], $rows[$back->code]['at']->toDateString()]);
        $this->assertSame(self::figures(OrdersReport::make(Period::of('month'), []))['الملغي'], self::figures($report)['ملغي']);
    }

    public function test_the_year_goes_month_by_month_and_agrees_with_the_other_reports(): void
    {
        $this->sold('2025-03-10', 'delivered', 200);
        $this->sold('2026-03-01 00:00:00', 'delivered', 250, order: ['shipping_fee' => 50]); // 300
        $this->sold('2026-03-31 23:59:59', 'cancelled');
        $a = $this->sold('2026-12-02', 'new', 333, 2, order: ['discount' => 71]);
        $a->items()->create(['kind' => 'custom', 'name_snapshot' => 'هدية', 'unit_price' => 100, 'qty' => 1]); // no cost
        $this->sold('2026-12-14 11:00', 'in_progress', null);

        $report = MonthsReport::make(Period::of('month'));
        $rows = self::rows($report);
        $this->assertCount(12, $rows);
        $this->assertSame(['مارس 2026', 1, 300, 1, 150, 200, 50.0], [$rows[2]['month'], $rows[2]['orders'], $rows[2]['sales'], $rows[2]['cancelled'], $rows[2]['profit'], $rows[2]['before'], $rows[2]['change']]);
        $this->assertNull($rows[4]['profit']);
        $this->assertSame('ديسمبر 2026', self::figures($report)['أحسن شهر']);
        $this->assertSame('سنة 2026', $report->period);

        foreach (['month' => 11, 'year' => null] as $key => $at) {
            $profit = new ProfitFigures(Period::of($key));
            $orders = self::figures(OrdersReport::make(Period::of($key), []));
            [$sales, $net] = $at === null ? [self::figures($report)['المبيعات'], self::figures($report)['صافي الربح']] : [$rows[$at]['sales'], $rows[$at]['profit']];
            $this->assertSame([$orders['المبيعات'], $profit->totals['sales'], ProfitFigures::profit($profit->totals)], [$sales, $sales, $net], $key);
        }

        $before = self::rows(MonthsReport::make(Period::of('last_year')));
        $this->assertSame(['ديسمبر 2025', 12], [$before[11]['month'], count($before)]);
        $this->assertCount(22, self::rows(MonthsReport::make(Period::of('all')))); // from the first order's month
    }

    public function test_a_chart_that_starts_on_the_day_the_clocks_go_forward_keeps_its_last_day(): void
    {
        Carbon::setTestNow('2027-05-06 12:00:00');
        CarbonImmutable::setTestNow('2027-05-06 12:00:00');
        $this->sold('2027-04-30 23:30:00', 'delivered');
        $this->sold('2027-05-06 10:00:00', 'delivered');
        $points = OrdersReport::make(Period::of('last7'), [])->chart['points'];
        $this->assertCount(7, $points);
        $this->assertSame([300, 0, 0, 0, 0, 0, 300], array_column($points, 'value'));
    }

    public function test_the_new_periods_are_on_the_page(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/admin/data')->assertOk()->assertSeeInOrder(['النهارده', 'امبارح', 'آخر 7 أيام', 'الشهر ده', 'الشهر اللي فات', 'السنة دي', 'السنة اللي فاتت', 'كل الفترات', 'من – إلى']);
        $this->get('/admin/data?period=last_year')->assertOk()->assertSee('value="last_year" checked', false);
        $this->get('/admin/profit?period=yesterday')->assertOk()->assertSee('يوم ٢٠٢٦/١٢/١٣');
    }

    /** @return array<string, array{0: string, 1: array{0: int, 1: ?int}}> */
    public static function papers(): array
    {
        return ['A4' => ['a4', [210, 297]], 'A5' => ['a5', [148, 210]], 'رول 80' => ['r80', [80, null]], 'رول 58' => ['r58', [58, null]], 'غلط' => ['../x', [210, 297]], 'مش للفاتورة' => ['a3', [210, 297]]];
    }

    #[DataProvider('papers')]
    public function test_the_invoice_comes_on_the_paper_asked_for(string $paper, array $size): void
    {
        $o = $this->sold('2026-12-01', 'new', qty: 2);
        $this->actingAs(User::factory()->create());
        $this->assertSize($this->get("/admin/orders/{$o->id}/invoice?paper=".rawurlencode($paper)), $size);
    }

    public function test_a_report_comes_on_the_paper_asked_for(): void
    {
        $this->actingAs(User::factory()->create());
        $this->sold('2026-12-01', 'new');
        foreach (['a5' => [148, 210], 'a3' => [297, 420], 'r80' => [210, 297]] as $paper => $size) { // a report has no roll
            $this->assertSize($this->get("/admin/data/governorates?format=pdf&paper={$paper}"), $size, turned: true);
            $this->assertSize($this->get("/admin/reports/orders?format=pdf&paper={$paper}"), $size, turned: true);
        }
    }

    public function test_the_pages_offer_the_paper(): void
    {
        $o = $this->sold('2026-12-01', 'new');
        $this->actingAs(User::factory()->create());
        foreach (['/admin/data', '/admin/orders', '/admin/profit'] as $page) {
            $this->get($page)->assertOk()->assertSee('مقاس ورق الـ PDF')->assertSee('value="a4" checked', false)->assertSee('value="a3"', false)->assertDontSee('value="r80"', false);
        }
        // the period opens the data page again: the size comes back with it
        $this->get('/admin/data?period=today&paper=a3')->assertSee('value="a3" checked', false);
        $this->get('/admin/data?paper=r80')->assertSee('value="a4" checked', false);

        $url = "/admin/orders/{$o->id}/invoice/print";
        $this->get($url)->assertOk()->assertSee('رول 80')->assertSee('رول 58')->assertDontSee('value="a3"', false)->assertSee('size:A5;margin:8mm', false)->assertSee('invoice?paper=a5', false);
        $this->get($url.'?paper=r58')->assertSee('sheet--r58 sheet--roll', false)->assertSee('invoice?paper=r58', false);
        $this->get($url.'?paper[]=x')->assertOk()->assertSee('value="a4" checked', false);
    }

    private function assertSize($response, array $mm, bool $turned = false): void
    {
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        preg_match('~/MediaBox \[0 0 ([\d.]+) ([\d.]+)\]~', (string) file_get_contents($response->baseResponse->getFile()->getPathname()), $m);
        $got = [(int) round($m[1] / 72 * 25.4), (int) round($m[2] / 72 * 25.4)];
        if ($turned && $got[0] > $got[1]) {
            $got = array_reverse($got);
        }
        $this->assertSame($mm[0], $got[0]);
        $mm[1] === null ? $this->assertGreaterThan($mm[0], $got[1]) : $this->assertSame($mm[1], $got[1]);
    }
}
