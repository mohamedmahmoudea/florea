<?php

namespace Tests\Feature\Monthly;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\MonthlyRedemption;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\CatalogExporter;
use App\Services\Monthly\MonthlyOffer;
use App\Services\OrderPlacer;
use App\Services\OrderRepricer;
use App\Services\OrderStatusChanger;
use App\Support\MonthlyCode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The rules of «كود الخصم الشهري» (docs/MONTHLY-CODE.md), one by one. */
class OfferTest extends TestCase
{
    use MonthlyFixtures, RefreshDatabase;

    private function refused(TestResponse $r, string $key = 'monthly_code', ?string $why = MonthlyOffer::REFUSED): void
    {
        $orders = Order::count();
        $r->assertStatus(422)->assertJsonPath("errors.{$key}.0", $why);
        $this->assertSame($orders, Order::count());
    }

    private function move(Order $o, string $to): void
    {
        app(OrderStatusChanger::class)->change($o->fresh(), OrderStatus::from($to), null, User::first() ?? User::factory()->create());
    }

    private function notes(Order $o): string
    {
        return $o->events()->pluck('note')->implode(' | ');
    }

    // ---------- off: the shop as it was ----------

    public function test_off_is_the_default_and_nothing_of_it_is_seen(): void
    {
        $this->assertFalse(MonthlyCode::normalize(null)['enabled']);
        $c = $this->customer();
        $this->getJson('/api/catalog')->assertOk()->assertJsonMissingPath('settings.monthly');
        $this->getJson('/api/account/me', $h = $this->auth($c))->assertOk()->assertJsonMissingPath('monthly');
        $this->getJson('/api/account/monthly', $h)->assertOk()->assertExactJson(['monthly' => null]);
        $this->refused($this->order($c));

        DB::enableQueryLog();
        $r = $this->order($c, null)->assertCreated();
        $this->assertStringNotContainsString('monthly', $r->getContent());
        foreach (DB::getQueryLog() as $q) {
            $this->assertStringNotContainsString('monthly_', $q['query']);
        }
    }

    public function test_an_order_goes_in_before_the_migration_has_run(): void
    {
        (include database_path('migrations/2026_12_24_000001_create_monthly_code.php'))->down();
        $this->assertFalse(Schema::hasColumn('orders', 'monthly_discount'));

        $this->getJson('/api/catalog')->assertOk()->assertJsonMissingPath('settings.monthly');
        $c = $this->customer();
        $o = $this->placed($this->order($c, null));
        $this->assertSame(self::TULIP, $o->total());
        $this->refused($this->order($c)); // a page that still thinks it is on
        $this->move($o, 'cancelled');
        $this->postJson('/api/track', ['code' => $o->code, 'phone' => '01012345678'])->assertOk();

        (include database_path('migrations/2026_12_24_000001_create_monthly_code.php'))->up();
        $this->assertTrue(Schema::hasColumn('orders', 'monthly_discount'));
    }

    public function test_an_older_page_still_places_its_order_while_it_is_on(): void
    {
        $this->on();
        $this->assertSame(0, (int) $this->placed($this->order($this->customer(), null))->monthly_discount);
        $this->assertSame(0, (int) $this->placed($this->order(null, null))->monthly_discount);
        $this->assertSame(0, MonthlyRedemption::count());
    }

    public function test_only_the_live_answer_tells_the_store_and_a_copy_never_does(): void
    {
        $this->on(['min_subtotal' => 300]);
        $this->getJson('/api/catalog')->assertJsonPath('settings.monthly', [
            'month' => '2026-12', 'code' => 'DECEMBER', 'amount' => 20, 'min' => 300, 'open' => true,
            'popup' => ['on' => true, 'repeat_days' => 7, 'members' => true, 'mobile' => true, 'desktop' => true],
        ]);
        $this->assertArrayNotHasKey('monthly', app(CatalogExporter::class)->forStore()['settings']);
    }

    // ---------- 1. the amount ----------

    public function test_it_comes_off_the_products_and_the_deposit_follows(): void
    {
        $this->on();
        $r = $this->order($this->customer());
        $r->assertCreated()->assertJsonPath('monthly_discount', 20)->assertJsonPath('total', 570)->assertJsonPath('deposit_due', 285);
        $o = $this->placed($r);
        $this->assertSame([20, 'DECEMBER', '2026-12', 570], [(int) $o->monthly_discount, $o->monthly_code, $o->monthly_month, $o->total()]);
        $this->assertSame('خصم شهر ديسمبر (DECEMBER)', $o->monthlyLabel());

        $o->update(['shipping_fee' => 70]);
        $this->assertSame(640, Order::withMoney()->find($o->id)->total()); // shipping is outside it
    }

    public function test_it_never_goes_above_the_products(): void
    {
        $this->on(['amount' => 1000]);
        $this->refused($this->order($c = $this->customer(), ['discount' => 1000]), 'monthly_total', MonthlyOffer::CHANGED);
        $o = $this->placed($this->order($c, ['discount' => self::TULIP]));
        $this->assertSame([self::TULIP, 0, 0], [(int) $o->monthly_discount, $o->total(), (int) $o->deposit_due]);
    }

    public function test_the_shop_s_own_offer_comes_first(): void
    {
        Product::whereKey('bouquet-tulip')->update(['discount_percent' => 50]);
        $this->on(['amount' => 400]);
        $o = $this->placed($this->order($this->customer(), ['items_total' => 295, 'discount' => 295]));
        $this->assertSame(295, (int) $o->monthly_discount);
    }

    public function test_the_minimum_counts_the_products(): void
    {
        $this->on(['min_subtotal' => 600]);
        $c = $this->customer();
        $this->refused($this->order($c));
        $this->assertSame(0, MonthlyRedemption::count());
        $this->order($c, qty: 2)->assertCreated()->assertJsonPath('monthly_discount', 20);
    }

    // ---------- 2. the month ----------

    public function test_the_month_is_cairo_s_to_the_last_minute_winter_and_summer(): void
    {
        foreach ([['2026-12-31 23:59:59', '2026-12', 'DECEMBER', 0], ['2027-01-01 00:00:00', '2027-01', 'JANUARY', 30], ['2027-07-31 23:59:59', '2027-07', 'JULY', 0], ['2027-08-01 00:00:00', '2027-08', 'AUGUST', 30],
            ['2027-04-01 00:30:00', '2027-04', 'APRIL', 29], ['2028-02-01 09:00:00', '2028-02', 'FEBRUARY', 28], ['2027-10-01 00:00:00', '2027-10', 'OCTOBER', 30]] as [$at, $month, $code, $left]) {
            $this->at($at);
            $t = MonthlyCode::term(MonthlyCode::normalize(['enabled' => true]));
            $this->assertSame([$month, $code, $left], [$t['month'], $t['code'], $t['days_left']], $at);
        }
    }

    public function test_the_code_of_a_month_stops_at_its_end_and_a_new_one_starts(): void
    {
        $this->on();
        $c = $this->customer();
        $this->at('2026-12-31 23:59:30');
        $this->order($c)->assertCreated();
        $this->refused($this->order($c));
        $this->at('2027-01-01 00:00:10');
        $this->refused($this->order($c)); // DECEMBER, from a page left open over midnight
        $this->order($c, ['code' => 'january'])->assertCreated();
        $this->assertSame(['2026-12', '2027-01'], MonthlyRedemption::orderBy('id')->pluck('month')->all());
        // nothing is carried over: a month not used is gone
        $this->at('2027-03-05 10:00');
        $this->order($c, ['code' => 'MARCH'])->assertCreated()->assertJsonPath('monthly_discount', 20);
        $this->refused($this->order($c, ['code' => 'FEBRUARY']));
    }

    public function test_a_month_can_have_its_own_name_amount_and_minimum_or_be_off(): void
    {
        $this->on(['min_subtotal' => 5000, 'months' => ['2026-12' => ['code' => 'winter-26', 'amount' => 45, 'min_subtotal' => 0], '2027-01' => ['off' => true]]]);
        $c = $this->customer();
        $this->refused($this->order($c, ['discount' => 45])); // the usual name is not this month's
        $this->order($c, ['code' => 'WINTER-26', 'discount' => 45])->assertCreated()->assertJsonPath('monthly_discount', 45);
        $this->at('2027-01-10 10:00');
        $this->refused($this->order($c, ['code' => 'JANUARY'], 20));
        $this->getJson('/api/catalog')->assertJsonPath('settings.monthly.open', false);
        $this->getJson('/api/account/monthly', $this->auth($c))->assertJsonPath('monthly.open', false);
        $this->at('2027-02-10 10:00');
        $this->order($c, ['code' => 'FEBRUARY'], 20)->assertCreated()->assertJsonPath('monthly_discount', 20);
    }

    // ---------- 3. the account ----------

    public function test_a_guest_is_told_to_sign_in_and_nothing_is_saved(): void
    {
        $this->on();
        $this->refused($this->order(null), why: MonthlyOffer::SIGN_IN);
        $this->assertSame([0, 0], [Order::count(), MonthlyRedemption::count()]);
    }

    public function test_a_new_account_has_it_at_once_and_only_once_a_month(): void
    {
        $this->at('2026-12-31 22:00');
        $this->on();
        $r = $this->postJson('/api/account/register', ['name' => 'منى حسن', 'phone' => '01099998888', 'password' => 'ward-1234'])->assertCreated();
        $r->assertJsonPath('monthly.used', false)->assertJsonPath('monthly.code', 'DECEMBER')->assertJsonPath('monthly.days_left', 0);
        $c = Customer::sole();
        $this->order($c)->assertCreated();
        $this->refused($this->order($c));
        $this->order($c, null)->assertCreated(); // without the code the order goes in
        $this->order($this->customer())->assertCreated(); // and the next account has its own
    }

    public function test_two_orders_at_once_one_has_it_and_the_other_is_not_saved(): void
    {
        $this->on();
        $c = $this->customer();
        $h = $this->auth($c);
        // the other order takes it after this one was checked and before it was saved
        Order::created(function (Order $o) use ($c) {
            static $done = false;
            if (! $done) {
                $done = true;
                DB::table('monthly_redemptions')->insert(['customer_id' => $c->id, 'month' => '2026-12', 'order_id' => $o->id, 'amount' => 20, 'created_at' => now()]);
            }
        });
        $this->postJson('/api/orders', ['client_ref' => (string) Str::uuid(), 'customer' => ['name' => 'سلمى', 'phone' => '01012345678', 'governorate' => 'القاهرة'],
            'items' => [['kind' => 'product', 'product_id' => 'bouquet-tulip', 'qty' => 1]], 'monthly' => ['code' => 'DECEMBER', 'items_total' => 590, 'discount' => 20]], $h)
            ->assertStatus(422)->assertJsonPath('errors.monthly_code.0', MonthlyOffer::REFUSED);
        $this->assertSame([0, 0], [Order::count(), OrderItem::count()]);
    }

    public function test_the_database_itself_keeps_one_a_month(): void
    {
        $c = $this->customer();
        MonthlyRedemption::create(['customer_id' => $c->id, 'month' => '2026-12', 'order_id' => Order::factory()->create()->id, 'amount' => 20]);
        MonthlyRedemption::create(['customer_id' => $c->id, 'month' => '2027-01', 'order_id' => Order::factory()->create()->id, 'amount' => 20]);
        $this->expectException(UniqueConstraintViolationException::class);
        MonthlyRedemption::create(['customer_id' => $c->id, 'month' => '2026-12', 'order_id' => Order::factory()->create()->id, 'amount' => 20]);
    }

    public function test_the_same_order_sent_twice_is_one_order_and_one_use(): void
    {
        $this->on();
        $c = $this->customer();
        $ref = ['client_ref' => (string) Str::uuid()];
        $first = $this->order($c, over: $ref)->assertCreated();
        $second = $this->order($c, over: $ref)->assertOk();
        $this->assertSame([$first->json('code'), 20, 570], [$second->json('code'), $second->json('monthly_discount'), $second->json('total')]);
        $this->order($c, null, 1, $ref)->assertOk()->assertJsonPath('monthly_discount', 20);
        $this->assertSame([1, 1], [Order::count(), MonthlyRedemption::count()]);
    }

    // ---------- 4. one code ----------

    public function test_the_two_codes_never_meet_in_one_order(): void
    {
        $this->on();
        $this->refused($this->order($this->customer(), over: ['family' => ['token' => 'F1.x.y', 'items_total' => 590, 'discount' => 50]]), why: MonthlyOffer::ONE_CODE);
        $this->assertSame(0, MonthlyRedemption::count());
    }

    // ---------- 5. cancelled, and back ----------

    public function test_a_cancelled_order_gives_it_back_while_the_month_runs(): void
    {
        $this->on();
        $c = $this->customer();
        $o = $this->placed($this->order($c));
        $this->move($o, 'cancelled');
        $this->assertStringContainsString('رجع لصاحب الحساب', $this->notes($o));
        $this->getJson('/api/account/monthly', $this->auth($c))->assertJsonPath('monthly.used', false)->assertJsonPath('monthly.history', []);
        $this->order($c)->assertCreated();
    }

    public function test_an_order_that_comes_back_takes_it_again_or_keeps_its_discount(): void
    {
        $this->on();
        $c = $this->customer();
        $o = $this->placed($this->order($c));
        $this->move($o, 'cancelled');
        $this->move($o, 'new');
        $this->assertSame($o->id, MonthlyRedemption::sole()->order_id);
        $this->assertStringContainsString('اتحسب على الطلب ده تاني', $this->notes($o));

        $this->move($o, 'cancelled');
        $other = $this->placed($this->order($c));
        $this->move($o, 'new');
        $this->assertSame($other->id, MonthlyRedemption::sole()->order_id);
        $this->assertSame(20, (int) $o->fresh()->monthly_discount);
        $this->assertStringContainsString('اتستخدم في طلب تاني، والخصم فضل', $this->notes($o));
    }

    public function test_a_month_that_is_over_is_not_given_back(): void
    {
        $this->on();
        $c = $this->customer();
        $o = $this->placed($this->order($c));
        $this->at('2027-01-02 10:00');
        $this->move($o, 'cancelled');
        $this->assertSame(1, MonthlyRedemption::count());
        $this->assertStringNotContainsString('رجع لصاحب', $this->notes($o));
        $this->move($o, 'new');
        $this->assertSame(20, (int) $o->fresh()->monthly_discount);
    }

    public function test_a_piece_taken_out_keeps_the_code_used_and_the_discount_within_the_products(): void
    {
        $this->on(['amount' => 700]);
        $c = $this->customer();
        $o = $this->placed($this->order($c, ['discount' => 700], 2));
        $this->assertSame([700, 480], [(int) $o->monthly_discount, $o->total()]);
        $before = $o->items_total;
        $o->items()->update(['qty' => 1]);
        app(OrderRepricer::class)->sync($o->fresh(), $before);
        $o = Order::withMoney()->find($o->id);
        $this->assertSame([590, 0, 0], [(int) $o->monthly_discount, $o->total(), (int) $o->deposit_due]);
        $this->assertSame(1, MonthlyRedemption::count());
        $o->items()->update(['qty' => 3]);
        app(OrderRepricer::class)->sync($o, 590);
        $this->assertSame([700, 1070], [(int) $o->fresh()->monthly_discount, Order::withMoney()->find($o->id)->total()]);
    }

    // ---------- 6. it changed on the way ----------

    public function test_a_value_a_price_or_a_switch_changed_on_the_way_stops_the_order(): void
    {
        $this->on();
        $c = $this->customer();
        $this->on(['amount' => 30]);
        $this->refused($this->order($c), 'monthly_total', MonthlyOffer::CHANGED);
        $this->on();
        Product::whereKey('bouquet-tulip')->update(['price' => 600]);
        $this->refused($this->order($c), 'monthly_total', MonthlyOffer::CHANGED);
        $this->on(['enabled' => false]);
        $this->refused($this->order($c, ['items_total' => 600]));
        $this->assertSame(0, MonthlyRedemption::count());
    }

    public function test_a_new_value_leaves_what_was_used_alone(): void
    {
        $this->on();
        $c = $this->customer();
        $o = $this->placed($this->order($c));
        $this->on(['amount' => 90]);
        $this->assertSame(20, (int) $o->fresh()->monthly_discount);
        $this->getJson('/api/account/monthly', $this->auth($c))->assertJsonPath('monthly.saved', 20)->assertJsonPath('monthly.history.0.amount', 20);
    }

    public function test_an_order_typed_in_the_dashboard_has_no_code(): void
    {
        $this->on();
        $o = app(OrderPlacer::class)->place(['customer' => ['name' => 'سلمى', 'phone' => '01012345678', 'governorate' => 'القاهرة'], 'items' => [['kind' => 'product', 'product_id' => 'bouquet-tulip', 'qty' => 1]],
            'monthly' => ['code' => 'DECEMBER', 'items_total' => 590, 'discount' => 20]], OrderSource::Whatsapp, User::factory()->create());
        $this->assertSame(0, (int) $o->fresh()->monthly_discount);
    }

    // ---------- 7. wherever the order's money is ----------

    public function test_the_discount_and_its_reason_follow_the_order_everywhere(): void
    {
        $this->on();
        $c = $this->customer();
        $o = $this->placed($this->order($c));
        $this->actingAs(User::factory()->create());
        $label = 'خصم شهر ديسمبر (DECEMBER)';
        $this->get("/admin/orders/{$o->id}")->assertOk()->assertSee('كود الخصم الشهري')->assertSee('DECEMBER · شهر ديسمبر');
        $this->get("/admin/orders/{$o->id}/invoice/print")->assertOk()->assertSee($label);
        $this->postJson('/api/track', ['code' => $o->code, 'phone' => '01012345678'])->assertOk()->assertJsonPath('monthly', ['month' => '2026-12', 'code' => 'DECEMBER', 'amount' => 20]);
    }

    public function test_the_account_sees_its_own_and_no_one_else_s(): void
    {
        $this->on();
        [$a, $b] = [$this->customer(), $this->customer()];
        $o = $this->placed($this->order($a));
        $this->getJson('/api/account/monthly', $this->auth($a))->assertJsonPath('monthly.order', $o->code)
            ->assertJsonPath('monthly.history', [['month' => '2026-12', 'code' => 'DECEMBER', 'amount' => 20, 'order' => $o->code]]);
        $this->getJson('/api/account/monthly', $this->auth($b))->assertJsonPath('monthly.history', [])->assertJsonPath('monthly.used', false);
        $this->getJson('/api/account/monthly')->assertUnauthorized();
        $this->putJson('/api/account/reminder', ['reminder' => false])->assertUnauthorized();
    }
}
