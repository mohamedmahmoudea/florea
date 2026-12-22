<?php

namespace Tests\Feature\Api;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrackTest extends TestCase
{
    use RefreshDatabase;

    private function order(array $over = []): Order
    {
        $o = Order::factory()->create(array_merge([
            'customer_name' => 'سلمى علي', 'phone' => '01012345678', 'address' => '12 شارع التحرير',
            'governorate' => 'الجيزة', 'notes' => 'ملاحظة خاصة', 'deposit_due' => 295,
        ], $over));
        $o->update(['code' => 'FL-0001']);
        $o->items()->create(['kind' => 'product', 'name_snapshot' => 'بوكيه توليب شنيل', 'unit_price' => 590, 'qty' => 1]);
        OrderEvent::create(['order_id' => $o->id, 'status' => 'new', 'at' => now(), 'note' => 'طلب من الموقع']);

        return $o;
    }

    public function test_track_returns_safe_summary(): void
    {
        $this->order();

        $res = $this->postJson('/api/track', ['code' => 'fl-0001', 'phone' => '+20 101 234 5678'])
            ->assertOk()
            ->assertJson(['code' => 'FL-0001', 'status' => 'new', 'status_label' => 'جديد', 'first_name' => 'سلمى', 'balance' => 590,
                'items' => [['name' => 'بوكيه توليب شنيل', 'qty' => 1]]]);

        $j = $res->json();
        foreach (['phone', 'address', 'customer_name', 'governorate', 'notes', 'id', 'client_ref'] as $k) {
            $this->assertArrayNotHasKey($k, $j);
        }
        $raw = $res->getContent();
        foreach (['01012345678', 'التحرير', 'علي', 'الجيزة', 'ملاحظة'] as $leak) {
            $this->assertStringNotContainsString($leak, $raw);
        }
        $this->assertSame('new', $j['events'][0]['status']);
        $this->assertSame('جديد', $j['events'][0]['label']);
        $this->assertNotEmpty($j['events'][0]['at']);
        $this->assertArrayNotHasKey('note', $j['events'][0]);
        $this->assertArrayNotHasKey('unit_price', $j['items'][0]);
    }

    /** A note logged later under the same status (colours changed, deposit updated) doesn't move the time the customer sees. */
    public function test_a_later_note_under_the_same_status_is_not_a_new_step(): void
    {
        $o = $this->order();
        $reached = now()->addHour()->startOfSecond();
        OrderEvent::create(['order_id' => $o->id, 'status' => 'in_progress', 'at' => $reached, 'note' => 'بدأنا الشغل']);
        OrderEvent::create(['order_id' => $o->id, 'status' => 'in_progress', 'at' => now()->addHours(2), 'note' => 'اتغيّرت ألوان «بوكيه»']);
        $o->update(['status' => OrderStatus::InProgress]);

        $events = $this->postJson('/api/track', ['code' => 'FL-0001', 'phone' => '01012345678'])->assertOk()->json('events');

        $this->assertSame(['new', 'in_progress'], array_column($events, 'status'));
        $this->assertSame($reached->timezone(config('app.timezone'))->toIso8601String(), $events[1]['at']);
    }

    public function test_item_names_follow_language_when_product_exists(): void
    {
        $this->artisan('florea:import-catalog');
        $o = $this->order();
        $o->items()->delete();
        $o->items()->create(['kind' => 'product', 'product_id' => 'bouquet-tulip', 'name_snapshot' => 'اسم قديم', 'unit_price' => 590, 'qty' => 1]);
        $o->items()->create(['kind' => 'custom', 'name_snapshot' => 'هدية مخصوصة: بوكيهات', 'unit_price' => null, 'qty' => 1]);

        $items = $this->postJson('/api/track', ['code' => 'FL-0001', 'phone' => '01012345678'])->assertOk()->json('items');

        $this->assertSame('Chenille tulip bouquet', $items[0]['name_en']);
        $this->assertSame('بوكيه توليب شنيل', $items[0]['name']);
        $this->assertSame('هدية مخصوصة: بوكيهات', $items[1]['name']);
        $this->assertSame('هدية مخصوصة: بوكيهات', $items[1]['name_en']);
    }

    public function test_wrong_phone_and_unknown_code_look_identical(): void
    {
        $this->order();

        $wrong = $this->postJson('/api/track', ['code' => 'FL-0001', 'phone' => '01099999999']);
        $unknown = $this->postJson('/api/track', ['code' => 'FL-9999', 'phone' => '01012345678']);
        $garbage = $this->postJson('/api/track', ['code' => ['x'], 'phone' => 'abc']);
        $empty = $this->postJson('/api/track', []);

        foreach ([$wrong, $unknown, $garbage, $empty] as $r) {
            $r->assertStatus(404);
            $this->assertSame(['error' => 'not_found'], $r->json());
        }
        $this->assertSame($wrong->getContent(), $unknown->getContent());
    }

    public function test_pending_price_hides_balance(): void
    {
        $this->order(['price_pending' => true]);

        $this->postJson('/api/track', ['code' => 'FL-0001', 'phone' => '01012345678'])
            ->assertOk()->assertJson(['price_pending' => true, 'balance' => null]);
    }

    public function test_balance_counts_payments_and_refunds(): void
    {
        $o = $this->order();
        $o->payments()->create(['amount' => 300, 'kind' => 'deposit', 'method' => 'cash', 'paid_at' => now()->toDateString()]);
        $o->payments()->create(['amount' => 100, 'kind' => 'refund', 'method' => 'cash', 'paid_at' => now()->toDateString()]);

        $this->postJson('/api/track', ['code' => 'FL-0001', 'phone' => '01012345678'])
            ->assertOk()->assertJson(['balance' => 390]);
    }

    public function test_cancelled_order_reports_its_status(): void
    {
        $this->order(['status' => OrderStatus::Cancelled]);

        $this->postJson('/api/track', ['code' => 'FL-0001', 'phone' => '01012345678'])
            ->assertOk()->assertJson(['status' => 'cancelled', 'status_label' => 'اتلغى']);
    }

    public function test_track_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/track', ['code' => 'FL-0001', 'phone' => '01012345678'])->assertStatus(404);
        }
        $this->postJson('/api/track', ['code' => 'FL-0001', 'phone' => '01012345678'])->assertStatus(429);
    }
}
