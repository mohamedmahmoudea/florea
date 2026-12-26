<?php

namespace Tests\Feature\Sizes;

use App\Enums\OrderStatus;
use App\Mail\OrderMail;
use App\Models\Order;
use App\Models\OrderItem;
use App\Reports\Datasets;
use App\Reports\Kit\Report;
use App\Reports\OrdersReport;
use App\Reports\Period;
use App\Reports\PrepareReport;
use App\Reports\PriceListReport;
use App\Reports\SizesReport;
use App\Reports\SoldItemsReport;
use App\Services\Attention;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The size wherever an order is read again: the reports, the invoice, the mails, the costs and «محتاج انتباهك». */
class ReportsTest extends TestCase
{
    use RefreshDatabase, SizeFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sizedProduct();
        $this->actingAs($this->owner());
    }

    /** @return list<array<string, mixed>> */
    private static function rows(Report $r, int $section = 0): array
    {
        return array_map(fn ($row) => (array) $row, iterator_to_array((fn () => yield from $r->sections[$section]->rows)(), false));
    }

    public function test_each_size_says_what_it_sold_cost_and_made_and_what_is_left(): void
    {
        $this->placed([['size_id' => $this->small->id, 'qty' => 2], ['size_id' => $this->medium->id]]);
        $this->placed([['size_id' => $this->small->id]])->update(['discount' => 30]);
        $back = $this->placed([['size_id' => $this->large->id]]);
        foreach ([OrderStatus::Shipped, OrderStatus::Returned, OrderStatus::ReturnReceived] as $to) {
            $this->moveTo($back->refresh(), $to);
        }
        $this->moveTo($this->placed([['size_id' => $this->medium->id]]), OrderStatus::Cancelled);

        $report = SizesReport::make(Period::of('month'));
        $rows = collect(self::rows($report))->keyBy('size');
        $pick = fn (string $size) => array_values(array_intersect_key($rows[$size], array_flip(['sold', 'returned', 'revenue', 'cost', 'profit', 'left'])));
        $this->assertEqualsCanonicalizing([3, 0, 450, 180, 240, null], $pick('صغير')); // 450 less the 30 off, less 3 × 60
        $this->assertEqualsCanonicalizing([1, 0, 300, 100, 200, 2], $pick('متوسط')); // it has no cost of its own: the product's
        $this->assertEqualsCanonicalizing([0, 1, 0, 0, 0, 1], $pick('كبير'));
        $this->assertSame('25–30 × 15 سم', $rows['صغير']['dims']);
        $this->assertSame(count($rows), SizesReport::count(Period::of('month')));

        $this->large->delete(); // it came back in the period, so it is still in it
        $this->assertSame('ممسوح', collect(self::rows(SizesReport::make(Period::of('month'))))->firstWhere('size', 'كبير')['state']);
        foreach (['pdf', 'xlsx'] as $format) {
            $this->get("/admin/data/sizes?format={$format}")->assertOk();
        }
        $this->assertTrue(Datasets::has('sizes'));
    }

    public function test_the_same_product_in_two_sizes_is_two_lines_to_prepare_and_two_sold(): void
    {
        $this->placed([['size_id' => $this->small->id], ['size_id' => $this->medium->id]]);
        $this->placed([['size_id' => $this->small->id, 'qty' => 2]]);
        $text = fn (Report $r) => json_encode(array_map(fn ($n) => self::rows($r, $n), array_keys($r->sections)), JSON_UNESCAPED_UNICODE);

        $prepare = $text(PrepareReport::make());
        $this->assertStringContainsString('صغير', $prepare);
        $this->assertStringContainsString('متوسط', $prepare);
        foreach ([SoldItemsReport::make(Period::of('month')), OrdersReport::make(Period::of('month'), []), PriceListReport::make()] as $r) {
            $this->assertStringContainsString('صغير', $text($r), $r->title);
            $this->assertStringContainsString('متوسط', $text($r), $r->title);
        }
        $this->assertStringContainsString('450', $text(PriceListReport::make()));
    }

    public function test_the_invoice_and_the_mails_say_the_size(): void
    {
        $this->product->update(['custom_size' => ['on' => true, 'mode' => 'area', 'per' => 600]]);
        $order = $this->placed([['size_id' => $this->small->id], ['custom_size' => ['length' => 100, 'width' => 100, 'notes' => 'كلام كتبته العميلة']]]);
        $this->get("/admin/orders/{$order->id}/invoice")->assertOk();
        $this->get("/admin/orders/{$order->id}/invoice/print")->assertOk()->assertSee('25–30 × 15 سم')->assertSee('مقاس خاص');

        // hers goes to an address nobody proved is hers: the shop's own words only, as with a custom piece
        (new OrderMail('order_received', $order))->assertSeeInHtml('المقاس: صغير (25–30 × 15 سم)')->assertSeeInText('مقاس خاص')->assertDontSeeInHtml('كلام كتبته العميلة');
        (new OrderMail('admin_new_order', $order))->assertSeeInHtml('كلام كتبته العميلة');
    }

    public function test_a_new_order_from_the_dashboard_picks_a_size(): void
    {
        $body = fn (array $item) => ['source' => 'whatsapp', 'customer' => ['name' => 'سلمى علي', 'phone' => '01012345678', 'governorate' => 'القاهرة'],
            'items' => [$item + ['kind' => 'product', 'product_id' => $this->product->id, 'qty' => 1]], 'shipping_fee' => 0, 'discount' => 0];
        $this->postJson('/admin/orders', $body([]))->assertUnprocessable();
        $this->postJson('/admin/orders', $body(['size_id' => $this->medium->id]))->assertOk();
        $this->assertSame(['متوسط', 300], [($i = OrderItem::query()->sole())->size['ar'], $i->unit_price]);
        $this->assertSame(2, $this->stock($this->medium));
    }

    public function test_old_items_take_the_cost_of_their_own_size(): void
    {
        $order = $this->placed([['size_id' => $this->small->id], ['size_id' => $this->medium->id], ['product_id' => 'bouquet-rose']]);
        OrderItem::query()->update(['unit_cost' => null]);
        $this->post('/admin/profit/costs')->assertRedirect();
        $this->assertSame([60, 100, null], $order->items()->orderBy('id')->pluck('unit_cost')->all());
    }

    public function test_a_size_that_is_running_out_asks_for_attention(): void
    {
        $count = function () {
            Attention::forget();

            return array_column(Attention::now()['shown'], 'count', 'key')['size_stock'] ?? 0;
        };
        $this->assertSame(1, $count()); // the large one, one left
        $this->get('/admin/products?need=stock')->assertOk()->assertSee('bouquet-tulip', false);
        $this->large->update(['stock' => 5]);
        $this->assertSame(0, $count());
        $this->medium->update(['stock' => 0]);
        $this->assertSame(1, $count());
        $this->product->update(['sizes_on' => false]);
        $this->assertSame(0, $count());
    }

    public function test_repricing_an_order_keeps_what_its_sizes_cost(): void
    {
        $order = $this->placed([['size_id' => $this->small->id, 'qty' => 2], ['size_id' => $this->large->id]]);
        $this->small->update(['price' => 999]);
        $this->actingAs($this->owner())->patchJson("/admin/orders/{$order->id}/items/{$order->items()->orderBy('id')->first()->id}", ['qty' => 3])->assertOk();
        $this->assertSame([150, 450], $order->items()->orderBy('id')->pluck('unit_price')->all());
        $this->assertSame(900, Order::withMoney()->find($order->id)->total());
    }
}
