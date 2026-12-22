<?php

namespace Tests\Feature\Reports;

use App\Models\Category;
use App\Models\Customer;
use App\Models\MailLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Reports\Datasets;
use App\Reports\Kit\Download;
use App\Reports\Kit\Report;
use App\Reports\OrdersReport;
use App\Reports\Period;
use App\Reports\ProfitFigures;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

/** «البيانات والتقارير»: every table in both formats, the workbook of them all, and figures that agree with the other reports. */
class DatasetsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-14 13:00:00');
        CarbonImmutable::setTestNow('2026-12-14 13:00:00');
        $this->admin = User::factory()->create(['name' => 'محمد']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function shop(): void
    {
        $flowers = Category::factory()->create(['id' => 'flowers', 'name_ar' => 'بوكيهات']);
        $lamps = Category::factory()->create(['id' => 'lamps', 'name_ar' => 'أباجورات', 'visible' => false]);
        Product::factory()->create(['id' => 'tulip', 'category_id' => $flowers->id, 'name_ar' => 'بوكيه توليب', 'price' => 500, 'discount_percent' => 10, 'cost' => 200]);
        Product::factory()->create(['id' => 'rose', 'category_id' => $flowers->id, 'name_ar' => 'وردة', 'price' => 100, 'visible' => false]);
        Product::factory()->create(['id' => 'lamp', 'category_id' => $lamps->id, 'name_ar' => 'أباجورة', 'price' => 900]);
        Product::factory()->create(['id' => 'gone', 'category_id' => $flowers->id, 'name_ar' => 'اتشالت'])->delete();

        $a = $this->order('FL-0001', '2026-12-02 10:00:00', ['governorate' => 'القاهرة', 'shipping_fee' => 70, 'discount' => 100, 'phone' => '01011111111', 'customer_name' => '=سلمى', 'email' => 'salma@example.com']);
        $this->item($a, 'tulip', 450, 2, 200);
        $this->item($a, 'rose', 100, 1, null);
        $b = $this->order('FL-0002', '2026-12-05 10:00:00', ['governorate' => 'الجيزة', 'phone' => '01022222222']);
        $this->item($b, null, 300, 1, 120);
        $this->item($b, 'gone', 50, 2, 10);
        $c = $this->order('FL-0003', '2026-12-06 10:00:00', ['governorate' => 'الجيزة', 'status' => 'cancelled']);
        $this->item($c, 'tulip', 450, 1, 200);
        $d = $this->order('FL-0004', '2026-12-07 10:00:00', ['governorate' => 'أسوان', 'price_pending' => true]);
        $this->item($d, null, null, 1, null);
        $old = $this->order('FL-0005', '2026-03-01 10:00:00', ['governorate' => 'أسوان', 'status' => 'delivered']); // and paid in full: on no list of what is waiting
        $this->item($old, 'lamp', 900, 1, null);

        foreach ([[$a, 500, 'deposit', 'كاش', '2026-12-02'], [$a, 470, 'balance', 'إنستاباي', '2026-12-14'], [$b, 200, 'deposit', 'كاش', '2026-12-01'], [$b, 50, 'refund', 'كاش', '2026-12-03'], [$old, 900, 'deposit', 'كاش', '2026-03-01']] as [$o, $amount, $kind, $method, $day]) {
            Payment::create(['order_id' => $o->id, 'amount' => $amount, 'kind' => $kind, 'method' => $method, 'paid_at' => $day, 'user_id' => $this->admin->id]);
        }
        Customer::create(['phone' => '01011111111', 'name' => 'سلمى', 'password' => 'secret-pass-1']);
        foreach ([['sent', '2026-12-02 10:00:00'], ['failed', '2026-12-02 11:00:00'], ['sent', '2026-11-02 10:00:00']] as [$status, $at]) {
            MailLog::forceCreate(['key' => 'order_received', 'order_id' => $a->id, 'recipient' => 'sa***@example.com', 'status' => $status, 'error' => $status === 'failed' ? 'السيرفر رفض العنوان ده (550)' : null, 'created_at' => $at]);
        }
    }

    private function order(string $code, string $at, array $over = []): Order
    {
        return Order::factory()->create(['code' => $code, 'created_at' => $at, 'updated_at' => $at] + $over);
    }

    private function item(Order $o, ?string $product, ?int $price, int $qty, ?int $cost): void
    {
        $o->items()->create(['kind' => $product ? 'product' : 'custom', 'product_id' => $product, 'name_snapshot' => $product ?? 'هدية مخصوصة', 'unit_price' => $price, 'qty' => $qty, 'unit_cost' => $cost]);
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

    /** @return array{0: string, 1: list<string>} every cell as one string, and the sheets' names */
    private function workbook(TestResponse $res): array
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
        preg_match_all('/<sheet name="([^"]+)"/', (string) $zip->getFromName('xl/workbook.xml'), $m);
        $zip->close();

        return [html_entity_decode($xml, ENT_QUOTES | ENT_XML1), $m[1]];
    }

    /** @return array<string, array{0: string}> */
    public static function keys(): array
    {
        return array_combine(array_keys(Datasets::ALL), array_map(fn ($k) => [$k], array_keys(Datasets::ALL)));
    }

    #[DataProvider('keys')]
    public function test_each_table_comes_in_both_formats_and_has_the_rows_it_says(string $key): void
    {
        $this->shop();
        $this->actingAs($this->admin);
        foreach (['month', 'today', 'all'] as $period) {
            $p = Period::of($period);
            $report = Datasets::make($key, $p);
            $this->assertCount(Datasets::count($key, $p), self::rows($report), "{$key} {$period}");
            foreach ($report->sections as $s) {
                // what the kit is told must be what it would have added up itself
                $rows = collect($s->rows)->values();
                $s->count === null || $this->assertSame($rows->count(), $s->count);
                foreach ($s->columns as $c) {
                    if ($c->total && $c->pdf && $s->totals !== null) {
                        $this->assertSame($rows->sum($c->key), $s->totals[$c->key], "{$key}.{$c->key}");
                    }
                }
            }
        }
        $pdf = $this->get("/admin/data/{$key}?period=all&format=pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($pdf->baseResponse->getFile()->getPathname()));
        $this->assertNotSame([], $this->workbook($this->get("/admin/data/{$key}?period=all&format=xlsx"))[1]);
    }

    public function test_an_empty_shop_still_gets_every_file(): void
    {
        $this->actingAs($this->admin)->get('/admin/data?period=all')->assertOk()->assertSee('فاضي');
        foreach (array_keys(Datasets::ALL) as $key) {
            foreach (['pdf', 'xlsx'] as $format) {
                Datasets::count($key, Period::of('all'));
                $this->assertNotNull(Download::make(Datasets::make($key, Period::of('all')), $format));
            }
        }
        $this->get('/admin/data/all?period=all')->assertOk();
    }

    public function test_the_page_lists_them_all_with_their_counts(): void
    {
        $this->shop();
        $page = $this->actingAs($this->admin)->get('/admin/data')->assertOk()->assertSee('نزّل كل البيانات (Excel)')->assertSee('كل الفترات');
        foreach (Datasets::ALL as $key => $d) {
            $page->assertSee($d['label'])->assertSee('/admin/data/'.$key, false);
        }
        $page->assertSee('٤ طلبات')->assertSee('كل البيانات الحالية');
        $this->get('/admin/data?period=all')->assertSee('٥ طلبات');
        $this->get('/admin/data?period=custom&from=2026-12-10')->assertOk()->assertSee('اكتب يوم البداية ويوم النهاية.');
        $this->get('/admin/more')->assertSee('/admin/data')->assertSee('البيانات والتقارير');
        // «كل الفترات» belongs to this page: a list page's own report falls back to the month
        $this->get('/admin/orders')->assertDontSee('كل الفترات');
        $this->get('/admin/profit?period=all')->assertOk()->assertSee('من ٢٠٢٦/١٢/٠١');
        $this->get('/admin/data/nothing')->assertNotFound();
    }

    public function test_the_workbook_has_a_sheet_for_each_table(): void
    {
        $this->shop();
        $res = $this->actingAs($this->admin)->get('/admin/data/all?period=all&format=pdf'); // always Excel
        $this->assertStringContainsString('florea-all-data-2026-12-14.xlsx', (string) $res->headers->get('Content-Disposition'));
        [$text, $sheets] = $this->workbook($res);
        $this->assertSame(['الملخص', ...array_column(Datasets::ALL, 'label')], $sheets);
        foreach (['FL-0001', 'FL-0005', 'كل الفترات', 'sa***@example.com', '=سلمى', 'هدايا مخصوصة (برّه الفئات)'] as $there) {
            $this->assertStringContainsString($there, $text);
        }
        [$text] = $this->workbook($this->get('/admin/data/all'));
        $this->assertStringNotContainsString('FL-0005', $text); // this month only
    }

    public function test_no_secret_is_in_any_file(): void
    {
        $this->shop();
        Order::where('code', 'FL-0001')->update(['client_ref' => '9d6f0a52-1111-4222-8333-444455556666']);
        DB::table('order_items')->limit(1)->update(['photo_path' => 'order-photos/secret.webp']);
        DB::table('customer_tokens')->insert(['customer_id' => Customer::first()->id, 'token' => 'token-hash-secret', 'created_at' => now()]);
        [$text] = $this->workbook($this->actingAs($this->admin)->get('/admin/data/all?period=all'));
        foreach (['$2y$', '9d6f0a52', 'order-photos', 'token-hash-secret', $this->admin->email, (string) $this->admin->password] as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }
    }

    public function test_guests_get_nothing(): void
    {
        foreach (['/admin/data', '/admin/data/all', ...array_map(fn ($k) => '/admin/data/'.$k, array_keys(Datasets::ALL))] as $url) {
            $this->get($url)->assertRedirect('/admin/login?next='.rawurlencode($url));
        }
    }

    public function test_the_sold_pieces_are_the_sales_and_the_profit_of_the_other_reports(): void
    {
        $this->shop();
        $p = Period::of('month');
        $r = Datasets::make('items', $p);
        $rows = self::rows($r);
        $profit = new ProfitFigures($p);

        $this->assertSame(['FL-0001', 'FL-0001', 'FL-0002', 'FL-0002'], array_column($rows, 'code'));
        $this->assertSame([900, 100, 300, 100], array_column($rows, 'total'));
        $this->assertSame([400, null, 120, 20], array_column($rows, 'cost'));
        $this->assertSame(100, array_sum(array_column($rows, 'discount')));
        $this->assertSame(ProfitFigures::profit($profit->totals), self::figures($r)['صافي الربح']);
        $this->assertSame(array_sum(array_column($rows, 'profit')), self::figures($r)['صافي الربح']);
        // pieces − discount + shipping is what the orders report calls sales
        $this->assertSame(self::figures(OrdersReport::make($p, []))['المبيعات'], 1400 - 100 + 70);
    }

    public function test_governorates_add_up_to_the_sales(): void
    {
        $this->shop();
        $r = Datasets::make('governorates', Period::of('month'));
        $this->assertSame([
            ['governorate' => 'القاهرة', 'orders' => 1, 'pieces' => 3, 'sales' => 970, 'share' => 70.8, 'average' => 970],
            ['governorate' => 'الجيزة', 'orders' => 1, 'pieces' => 3, 'sales' => 400, 'share' => 29.2, 'average' => 400],
        ], self::rows($r));
        $this->assertSame(self::figures(OrdersReport::make(Period::of('month'), []))['المبيعات'], self::figures($r)['المبيعات']);
    }

    public function test_payments_go_by_the_day_they_were_paid_and_a_refund_is_a_minus(): void
    {
        $this->shop();
        $r = Datasets::make('payments', Period::of('month'));
        $this->assertSame(['دخل في الفترة' => 1170, 'عربون' => 700, 'باقي المبلغ' => 470, 'رجع للعملاء' => 50, 'الصافي' => 1120, 'عدد الدفعات' => 4], self::figures($r));
        $this->assertSame([200, 500, -50, 470], array_column(self::rows($r), 'amount')); // the first and the last day of the period are in
        $this->assertSame(['كاش' => 650, 'إنستاباي' => 470], array_column(self::rows($r, 1), 'net', 'method'));
        $this->assertSame('محمد', self::rows($r)[0]['by']);
    }

    public function test_the_price_list_shows_the_cost_and_what_is_left(): void
    {
        $this->shop();
        $rows = array_column(self::rows(Datasets::make('prices', Period::of('today'))), null, 'code');
        $this->assertSame(['price' => 500, 'sale' => 450, 'state' => 'ظاهر', 'cost' => 200, 'profit' => 250, 'margin' => 55.6], array_intersect_key($rows['tulip'], array_flip(['price', 'sale', 'state', 'cost', 'profit', 'margin'])));
        $this->assertNull($rows['rose']['margin']);
        $this->assertSame(['مخفي', 'فئته مخفية'], [$rows['rose']['state'], $rows['lamp']['state']]);
        $this->assertArrayNotHasKey('gone', $rows);
    }

    public function test_categories_count_their_products_and_sales(): void
    {
        $this->shop();
        $rows = collect(self::rows(Datasets::make('categories', Period::of('month'))))->keyBy('name');
        $this->assertSame([2, 1, 5, 1100], [$rows['بوكيهات']['products'], $rows['بوكيهات']['shown'], $rows['بوكيهات']['sold'], $rows['بوكيهات']['revenue']]); // what a deleted product sold stays in
        $this->assertSame([1, 0], [$rows['أباجورات']['products'], $rows['أباجورات']['sold']]);
        $this->assertSame([null, 300], [$rows['هدايا مخصوصة (برّه الفئات)']['products'], $rows['هدايا مخصوصة (برّه الفئات)']['revenue']]);
    }

    public function test_the_lists_that_had_no_report_have_the_button(): void
    {
        Category::factory()->create();
        $this->actingAs($this->admin);
        foreach (['categories', 'mails'] as $page) {
            $this->get('/admin/'.$page)->assertOk()->assertSee('data-report-open', false)->assertSee('/admin/data/'.$page, false);
        }
        $this->from('/admin/mails')->get('/admin/data/mails?period=custom')->assertRedirect('/admin/mails')->assertSessionHas('error');
    }

    public function test_downloads_are_slowed_down_with_the_other_reports(): void
    {
        $this->actingAs($this->admin);
        for ($i = 0; $i < 20; $i++) {
            $this->get('/admin/data/mails?format=xlsx')->assertOk();
        }
        $this->from('/admin/data')->get('/admin/data/all')->assertRedirect('/admin/data')->assertSessionHas('error');
    }
}
