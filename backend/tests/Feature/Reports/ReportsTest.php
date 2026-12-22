<?php

namespace Tests\Feature\Reports;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Reports\CustomersReport;
use App\Reports\Kit\Report;
use App\Reports\OrderInvoice;
use App\Reports\OrdersReport;
use App\Reports\Period;
use App\Reports\ProductsReport;
use App\Support\Fmt;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

/** The «تقرير» buttons: both formats of each report, the page's filters, the period, and figures equal to the dashboard's. */
class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private const ORDERS = '/admin/reports/orders';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-14 13:00:00');
        CarbonImmutable::setTestNow('2026-12-14 13:00:00');
        $this->admin = User::factory()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @param list<array{0: ?int, 1: int, 2?: ?string}> $items price, pieces, product */
    private function order(string $code, string $at, array $items = [[500, 1]], array $over = [], int $paid = 0): Order
    {
        $o = Order::factory()->create(['code' => $code, 'created_at' => $at, 'updated_at' => $at] + $over);
        foreach ($items as $i) {
            $o->items()->create(['kind' => isset($i[2]) ? 'product' : 'custom', 'product_id' => $i[2] ?? null, 'name_snapshot' => 'بوكيه توليب', 'unit_price' => $i[0], 'qty' => $i[1]]);
        }
        if ($paid) {
            Payment::create(['order_id' => $o->id, 'amount' => $paid, 'kind' => 'deposit', 'method' => 'كاش', 'paid_at' => $at]);
        }

        return $o;
    }

    /** @return array<string, mixed> label => value */
    private static function figures(Report $r): array
    {
        return array_column($r->figures, 'value', 'label');
    }

    /** @return list<array<string, mixed>> */
    private static function rows(Report $r, int $section = 0): array
    {
        return collect($r->sections[$section]->rows)->values()->all();
    }

    /** Every cell of a downloaded workbook as one string; it must be a real workbook. */
    private function workbook(TestResponse $res): string
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($res->assertOk()->baseResponse->getFile()->getPathname()) === true);
        for ($xml = '', $i = 0; $i < $zip->numFiles; $i++) {
            if (str_ends_with($zip->getNameIndex($i), '.xml')) {
                $part = (string) $zip->getFromIndex($i);
                $this->assertNotFalse(simplexml_load_string($part), $zip->getNameIndex($i));
                $xml .= $part;
            }
        }
        $zip->close();

        return html_entity_decode($xml, ENT_QUOTES | ENT_XML1);
    }

    public function test_guests_go_to_login_and_nothing_is_indexed(): void
    {
        $o = $this->order('FL-0001', '2026-12-10 10:00:00');
        foreach ([self::ORDERS, '/admin/reports/customers', '/admin/reports/products', '/admin/reports/profit', '/admin/profit', "/admin/orders/{$o->id}/invoice"] as $url) {
            $this->get($url)->assertRedirect('/admin/login?next='.rawurlencode($url));
        }
        $this->actingAs($this->admin)->get(self::ORDERS)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_every_report_comes_as_a_pdf_and_as_a_workbook(): void
    {
        $p = Product::factory()->create(['id' => 'tulip', 'name_ar' => 'بوكيه توليب', 'cost' => 200]);
        $this->order('FL-0001', '2026-12-10 10:00:00', [[500, 2, $p->id]]);
        $this->actingAs($this->admin);

        foreach (['orders', 'customers', 'products', 'profit'] as $report) {
            $pdf = $this->get("/admin/reports/{$report}?format=pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', (string) file_get_contents($pdf->baseResponse->getFile()->getPathname()));
            $this->assertStringContainsString("florea-{$report}-2026-12-14.pdf", (string) $pdf->headers->get('Content-Disposition'));

            $xlsx = $this->get("/admin/reports/{$report}?format=xlsx")->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            $this->assertStringContainsString('من 2026/12/01 إلى 2026/12/14', $this->workbook($xlsx));
        }
    }

    public function test_a_shop_with_no_orders_still_gets_its_reports(): void
    {
        $this->actingAs($this->admin);
        foreach (['orders', 'customers', 'products', 'profit'] as $report) {
            $this->get("/admin/reports/{$report}?format=pdf")->assertOk();
            $this->get("/admin/reports/{$report}?format=xlsx")->assertOk();
        }
        $this->get('/admin/profit')->assertOk()->assertSee('مفيش مبيعات في الفترة دي');
    }

    public function test_the_orders_report_matches_the_today_card(): void
    {
        $this->order('FL-0001', '2026-12-01 00:00:00', [[500, 2]], ['shipping_fee' => 70, 'discount' => 50], 300);
        $this->order('FL-0002', '2026-12-14 12:59:00', [[650, 1]], ['family_discount' => 40], 610);
        $this->order('FL-0003', '2026-12-05 09:00:00', [[900, 1]], ['status' => 'cancelled'], 200);
        $this->order('FL-0004', '2026-12-06 09:00:00', [[null, 1]], ['price_pending' => true], 100);
        $this->order('FL-0005', '2026-11-30 23:59:59', [[999, 1]]);

        $r = OrdersReport::make(Period::of('month'), []);
        $f = self::figures($r);
        $this->assertSame(['عدد الطلبات' => 4, 'المبيعات' => 1630, 'متوسط الطلب' => 815, 'المدفوع' => 1210, 'الباقي على العملاء' => 720, 'الملغي' => 1], $f);
        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertSee(Fmt::money(1630));

        // the table adds up to the figures
        $rows = self::rows($r);
        $this->assertSame(['FL-0001', 'FL-0002', 'FL-0003', 'FL-0004'], collect($rows)->pluck('code')->sort()->values()->all());
        $this->assertSame($f['المبيعات'], array_sum(array_column($rows, 'total')));
        $this->assertSame($f['المدفوع'], array_sum(array_column($rows, 'paid')));
        $this->assertSame($f['الباقي على العملاء'], array_sum(array_column($rows, 'remaining')));
        $this->assertSame($f['المبيعات'], array_sum(array_column(self::rows($r, 1), 'total')));
        $this->assertSame($f['المبيعات'], array_sum(array_column($r->chart['points'], 'value')));
        $this->assertStringContainsString('السعر لسه ماتحددش في طلب واحد', implode(' ', $r->notes));
    }

    public function test_the_pages_filters_go_with_the_report_and_are_printed_on_it(): void
    {
        $this->order('FL-0001', '2026-12-10 10:00:00', over: ['customer_name' => 'سلمى علي', 'status' => 'ready']);
        $this->order('FL-0002', '2026-12-10 11:00:00', over: ['customer_name' => 'منى حسن', 'status' => 'ready', 'source' => 'whatsapp']);
        $this->order('FL-0003', '2026-12-10 12:00:00', over: ['customer_name' => 'سلمى فؤاد']);
        $this->actingAs($this->admin);

        $x = $this->workbook($this->get(self::ORDERS.'?format=xlsx&status=ready&q='.urlencode('سلمى')));
        $this->assertStringContainsString('سلمى علي', $x);
        $this->assertStringNotContainsString('منى حسن', $x);
        $this->assertStringNotContainsString('سلمى فؤاد', $x);
        $this->assertStringContainsString('«سلمى»', $x);

        $x = $this->workbook($this->get(self::ORDERS.'?format=xlsx&source=whatsapp'));
        $this->assertStringContainsString('منى حسن', $x);
        $this->assertStringNotContainsString('سلمى علي', $x);

        // the panel on the page carries them, and says so
        $this->get('/admin/orders?status=ready&q='.urlencode('سلمى'))->assertOk()
            ->assertSee('<input type="hidden" name="status" value="ready">', false)
            ->assertSee('<input type="hidden" name="q" value="سلمى">', false)
            ->assertSee('الفلتر اللي على الصفحة داخل في التقرير');
        // an invented filter is no filter
        $this->get(self::ORDERS.'?format=xlsx&status=nope&source[]=x&q[]=y')->assertOk();
    }

    public function test_the_periods_start_and_end_on_cairo_days(): void
    {
        $days = fn (string $key) => [($p = Period::of($key))->from->toDateString(), $p->to->toDateString()];
        $this->assertSame(['2026-12-14', '2026-12-14'], $days('today'));
        $this->assertSame(['2026-12-08', '2026-12-14'], $days('last7'));
        $this->assertSame(['2026-12-01', '2026-12-14'], $days('month'));
        $this->assertSame(['2026-11-01', '2026-11-30'], $days('last_month'));
        $this->assertSame(['2026-01-01', '2026-12-14'], $days('year'));
        $this->assertSame(['2026-12-13', '2026-12-13'], $days('yesterday'));
        $this->assertSame(['2025-01-01', '2025-12-31'], $days('last_year'));

        foreach (['2026-11-09 23:59:59', '2026-11-10 00:00:00', '2026-11-12 23:59:59', '2026-11-13 00:00:00'] as $i => $at) {
            $this->order('FL-000'.($i + 1), $at);
        }
        $x = $this->workbook($this->actingAs($this->admin)->get(self::ORDERS.'?format=xlsx&period=custom&from=2026-11-10&to=2026-11-12'));
        $this->assertStringNotContainsString('FL-0001', $x);
        $this->assertStringContainsString('FL-0002', $x);
        $this->assertStringContainsString('FL-0003', $x);
        $this->assertStringNotContainsString('FL-0004', $x);
    }

    public function test_last_month_seen_from_the_31st(): void
    {
        Carbon::setTestNow('2026-12-31 10:00:00');
        CarbonImmutable::setTestNow('2026-12-31 10:00:00');
        $p = Period::of('last_month');
        $this->assertSame(['2026-11-01', '2026-11-30'], [$p->from->toDateString(), $p->to->toDateString()]);
    }

    public function test_a_wrong_period_is_said_in_words_on_its_page(): void
    {
        $this->actingAs($this->admin);
        foreach (['from=2026-12-10&to=2026-12-01', 'from=2025-01-01&to=2026-12-01', 'from=2026-12-10', 'from=2026-02-31&to=2026-03-01', 'from=abc&to[]=x'] as $query) {
            $this->get(self::ORDERS.'?format=pdf&period=custom&'.$query)->assertRedirect('/admin/orders');
            $message = (string) session('error');
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $message, $query);
            $this->get('/admin/profit?period=custom&'.$query)->assertOk()->assertSee($message);
        }
        $this->get(self::ORDERS.'?format=xlsx&period=custom&from=2025-12-14&to=2026-12-14')->assertOk(); // 366 days
        $this->get(self::ORDERS.'?format=xlsx&period=custom&from=2025-12-13&to=2026-12-14')->assertRedirect('/admin/orders');
    }

    public function test_downloads_are_slowed_down(): void
    {
        $this->actingAs($this->admin);
        for ($i = 0; $i < 20; $i++) {
            $this->get('/admin/reports/customers?format=xlsx')->assertOk();
        }
        $this->from('/admin/customers')->get('/admin/reports/customers?format=xlsx')->assertRedirect('/admin/customers')->assertSessionHas('error');
    }

    public function test_customers_report(): void
    {
        $this->order('FL-0001', '2026-10-01 10:00:00', over: ['phone' => '01011111111', 'customer_name' => 'سلمى القديمة']);
        $this->order('FL-0002', '2026-12-02 10:00:00', [[700, 1]], ['phone' => '01011111111', 'customer_name' => 'سلمى علي']);
        $this->order('FL-0003', '2026-12-03 10:00:00', [[300, 1]], ['phone' => '01022222222', 'customer_name' => 'منى حسن']);
        $this->order('FL-0004', '2026-12-03 10:00:00', over: ['phone' => '01033333333', 'status' => 'cancelled']);
        $this->order('FL-0005', '2026-12-04 10:00:00', [[null, 1]], ['phone' => '01022222222', 'customer_name' => 'منى حسن', 'price_pending' => true]);

        $r = CustomersReport::make(Period::of('month'), []);
        $this->assertSame([2, 1, 2, 1000], array_values(self::figures($r)));
        $rows = self::rows($r);
        $this->assertSame(['01011111111', '01022222222'], array_column($rows, 'phone'));
        $this->assertSame(['سلمى علي', 'منى حسن'], array_column($rows, 'name'));
        $this->assertSame(['منى حسن'], array_column(self::rows(CustomersReport::make(Period::of('month'), ['q' => 'منى'])), 'name'));
    }

    public function test_the_accounts_page_has_its_own_list(): void
    {
        Customer::create(['phone' => '01055555555', 'name' => 'هبة', 'password' => 'secret-pass-1']);
        $this->actingAs($this->admin);
        $this->get('/admin/customers?accounts=1')->assertOk()->assertSee('data-report-open', false)->assertSee('name="accounts" value="1"', false);
        $x = $this->workbook($this->get('/admin/reports/customers?format=xlsx&accounts=1'));
        $this->assertStringContainsString('هبة', $x);
        $this->assertStringContainsString('01055555555', $x);
        $this->assertStringNotContainsString('$2y$', $x);
    }

    public function test_products_report(): void
    {
        Product::factory()->create(['id' => 'a', 'name_ar' => 'بوكيه أحمر', 'price' => 500, 'discount_percent' => 10]);
        Product::factory()->create(['id' => 'b', 'name_ar' => 'ميدالية', 'price' => 100]);
        $this->order('FL-0001', '2026-12-02 10:00:00', [[450, 2, 'a'], [100, 1, 'b']]);
        $this->order('FL-0002', '2026-12-02 10:00:00', [[450, 5, 'a']], ['status' => 'cancelled']);
        $this->order('FL-0003', '2026-11-02 10:00:00', [[450, 5, 'a']]);

        $codes = fn (array $f) => array_column(self::rows(ProductsReport::make(Period::of('month'), $f)), 'code');
        $r = ProductsReport::make(Period::of('month'), []);
        $this->assertSame([2, 3, 1000, 0], array_values(self::figures($r)));
        $rows = collect(self::rows($r))->keyBy('code');
        $this->assertSame([2, 900], [$rows['a']['sold'], $rows['a']['revenue']]);
        $this->assertSame(['a'], $codes(['q' => 'احمر'])); // the page's search box folds the letters too
        $this->assertSame(['a'], $codes(['discount' => 'on']));
        $this->assertSame([], $codes(['cat' => 'nowhere']));
    }

    public function test_the_invoice_has_the_order_and_never_the_shops_side(): void
    {
        $o = $this->order('FL-0007', '2026-12-10 10:00:00', [[500, 2]], ['customer_name' => 'سلمى علي', 'governorate' => 'الجيزة', 'address' => 'شارع ١٠', 'shipping_fee' => 70, 'discount' => 50, 'notes' => 'سر داخلي'], 300);
        $o->items()->update(['unit_cost' => 137, 'colors' => 'روز']);

        $data = OrderInvoice::data(Order::withMoney()->with('items')->find($o->id));
        $this->assertSame([1000, 70, -50, 1020, 300, 720], array_column($data['sums'], 'value'));
        $all = json_encode($data, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('"الجيزة، شارع ١٠"', $all);
        $this->assertStringContainsString('الألوان: روز', $all);
        $this->assertStringNotContainsString('137', $all);
        $this->assertStringNotContainsString('cost', $all);
        $this->assertStringNotContainsString('سر داخلي', $all);

        $this->actingAs($this->admin)->get("/admin/orders/{$o->id}")->assertOk()->assertSee('فاتورة PDF');
        $res = $this->get("/admin/orders/{$o->id}/invoice")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('florea-invoice-FL-0007.pdf', (string) $res->headers->get('Content-Disposition'));
        $this->get('/admin/orders/999/invoice')->assertNotFound();
    }

    public function test_more_lists_the_page(): void
    {
        $this->actingAs($this->admin)->get('/admin/more')->assertOk()->assertSee('/admin/profit')->assertSee('الأرباح');
    }
}
