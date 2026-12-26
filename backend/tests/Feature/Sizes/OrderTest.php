<?php

namespace Tests\Feature\Sizes;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Setting;
use App\Models\User;
use App\Services\OrderItemEditor;
use App\Services\OrderPlacer;
use App\Support\Today;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** The money and the stock of an order in sizes. */
class OrderTest extends TestCase
{
    use RefreshDatabase, SizeFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sizedProduct();
    }

    public function test_an_order_is_priced_dated_and_copied_from_its_size(): void
    {
        $this->order([['size_id' => $this->small->id, 'qty' => 2], ['size_id' => $this->large->id]])->assertCreated()
            ->assertJson(['items_total' => 750, 'deposit_due' => 375, 'due_date' => Today::date()->addDays(9)->toDateString()]);

        [$small, $large] = OrderItem::query()->orderBy('id')->get()->all();
        $this->assertSame([150, 60, $this->small->id, null], [$small->unit_price, $small->unit_cost, $small->size_id, $small->stock_taken]);
        $this->assertSame(['ar' => 'صغير', 'en' => 'Small', 'dimsAr' => '25–30 × 15 سم', 'dimsEn' => '25–30 × 15 cm', 'lead' => 3], $small->size);
        $this->assertSame([450, 100, 1], [$large->unit_price, $large->unit_cost, $large->stock_taken]); // its cost is the product's own
        $this->assertSame('صغير (25–30 × 15 سم)', $small->sizeLine());
    }

    public function test_a_line_with_no_size_or_a_wrong_one_is_refused_by_name(): void
    {
        $other = $this->product->id === 'bouquet-rose' ? null : 'bouquet-rose';
        $this->small->update(['available' => false]);
        $cases = [[[], 'اختار المقاس من'], [['size_id' => 99999], 'مابقاش موجود'], [['size_id' => $this->small->id], 'مش متوفر'], [['product_id' => $other, 'size_id' => $this->small->id], 'مابقاش موجود']];
        foreach ($cases as [$line, $says]) {
            $r = $this->order([$line])->assertUnprocessable();
            $this->assertStringContainsString($says, $r->json('message'));
            $this->assertArrayHasKey('items.0.size_id', $r->json('errors'));
        }
        $this->large->delete();
        $this->order([['size_id' => $this->large->id]])->assertUnprocessable();
        $this->assertSame(0, Order::count());
    }

    public function test_two_orders_on_the_last_piece_only_one_has_it(): void
    {
        $this->placed([['size_id' => $this->large->id]]);
        $this->order([['size_id' => $this->large->id]])->assertUnprocessable();

        $this->assertSame([0, 1], [$this->stock($this->large), Order::count()]);
    }

    public function test_the_guard_holds_when_the_size_ran_out_after_it_was_read(): void
    {
        // both lines were read while there were 3: the second finds 1 and the whole order is undone
        $this->order([['size_id' => $this->medium->id, 'qty' => 2], ['size_id' => $this->medium->id, 'qty' => 2]])->assertUnprocessable()
            ->assertJsonPath('message', 'مقاس «متوسط» من «'.$this->product->name_ar.'» باقي منه 1 بس.');

        $this->assertSame([3, 0], [$this->stock($this->medium), Order::count()]);
    }

    public function test_the_same_order_sent_twice_takes_its_pieces_once(): void
    {
        $ref = ['client_ref' => '7b6f6d2e-59a5-4d57-8f0e-1c1d3f1c2a11'];
        $this->order([['size_id' => $this->medium->id]], $ref)->assertCreated();
        $this->order([['size_id' => $this->medium->id]], $ref)->assertOk();

        $this->assertSame(2, $this->stock($this->medium));
    }

    public function test_cancel_gives_back_once_and_uncancel_takes_again_or_is_refused(): void
    {
        $order = $this->placed([['size_id' => $this->medium->id, 'qty' => 2], ['size_id' => $this->small->id]]);
        $this->assertSame(1, $this->stock($this->medium));

        $this->moveTo($order, OrderStatus::Cancelled);
        $this->moveTo($order, OrderStatus::Cancelled);
        $this->moveTo($order, OrderStatus::ReturnReceived); // ended either way: nothing more to give
        $this->assertSame(3, $this->stock($this->medium));
        $this->assertStringContainsString('رجع للمخزون قطعتين', $order->events()->where('status', 'cancelled')->value('note'));

        $this->moveTo($order, OrderStatus::New);
        $this->assertSame(1, $this->stock($this->medium));
        $this->assertNull($this->stock($this->small)); // made to order: never counted

        $this->moveTo($order, OrderStatus::Cancelled);
        $this->placed([['size_id' => $this->medium->id, 'qty' => 2]]);
        try {
            $this->moveTo($order, OrderStatus::New);
            $this->fail('the pieces are gone');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('باقي منه 1 بس', $e->getMessage());
        }
        $this->assertSame(['cancelled', 1], [$order->refresh()->status->value, $this->stock($this->medium)]);
    }

    public function test_a_return_gives_back_only_when_it_arrives(): void
    {
        $order = $this->placed([['size_id' => $this->large->id]]);
        $this->moveTo($order, OrderStatus::Shipped);
        $this->moveTo($order, OrderStatus::Returned);
        $this->assertSame(0, $this->stock($this->large));

        $this->moveTo($order, OrderStatus::ReturnReceived);
        $this->assertSame(1, $this->stock($this->large));
        $this->actingAs($this->owner())->deleteJson('/admin/orders/'.$order->id)->assertOk(); // deleted afterwards: not twice
        $this->assertSame(1, $this->stock($this->large));
    }

    public function test_deleting_an_order_gives_its_pieces_back(): void
    {
        $order = $this->placed([['size_id' => $this->medium->id, 'qty' => 3]]);
        $this->actingAs($this->owner())->deleteJson('/admin/orders/'.$order->id)->assertOk();

        $this->assertSame([3, 0], [$this->stock($this->medium), Order::count()]);
    }

    public function test_changing_the_quantity_moves_the_stock(): void
    {
        $order = $this->placed([['size_id' => $this->medium->id]]);
        $item = $order->items()->first();
        $to = fn (int $qty) => $this->actingAs($this->owner())->patchJson("/admin/orders/{$order->id}/items/{$item->id}", ['qty' => $qty]);

        $to(3)->assertOk();
        $this->assertSame(0, $this->stock($this->medium));
        $to(4)->assertUnprocessable();
        $this->assertSame([3, 0], [$item->refresh()->qty, $this->stock($this->medium)]);
        $to(1)->assertOk();
        $this->assertSame(2, $this->stock($this->medium));

        $this->moveTo($order, OrderStatus::Cancelled);
        $to(2)->assertOk(); // it holds nothing now
        $this->assertSame(3, $this->stock($this->medium));
        $this->moveTo($order, OrderStatus::New);
        $this->assertSame(1, $this->stock($this->medium));
    }

    public function test_replacing_adding_and_removing_a_piece_moves_the_stock(): void
    {
        $order = $this->placed([['size_id' => $this->large->id]]);
        $item = $order->items()->first();
        $body = fn (array $more) => ['seen' => OrderItemEditor::stamp($order), 'kind' => 'product', 'product_id' => $this->product->id, 'unit_price' => 300, 'qty' => 1] + $more;
        $this->actingAs($this->owner());

        // the same product in another size is a real change; the very same size is not
        $this->putJson("/admin/orders/{$order->id}/items/{$item->id}", $body(['size_id' => $this->large->id]))->assertUnprocessable();
        $this->putJson("/admin/orders/{$order->id}/items/{$item->id}", ['qty' => 2] + $body(['size_id' => $this->medium->id]))->assertOk();
        $this->assertSame([1, 1], [$this->stock($this->large), $this->stock($this->medium)]);
        $this->assertSame(['متوسط', 2], [$item->refresh()->size['ar'], $item->stock_taken]);

        $this->postJson("/admin/orders/{$order->id}/items", $body(['size_id' => $this->large->id]))->assertOk();
        $this->assertSame(0, $this->stock($this->large));
        $this->postJson("/admin/orders/{$order->id}/items", $body(['size_id' => $this->large->id]))->assertUnprocessable();
        $this->postJson("/admin/orders/{$order->id}/items", $body([]))->assertUnprocessable(); // no size said

        $this->deleteJson("/admin/orders/{$order->id}/items/{$item->id}", ['seen' => OrderItemEditor::stamp($order)])->assertOk();
        $this->assertSame([0, 3], [$this->stock($this->large), $this->stock($this->medium)]);
        $this->assertStringContainsString('متوسط', $order->events()->get()->pluck('note')->implode(' | '));
    }

    public function test_a_size_edited_or_deleted_later_changes_no_order(): void
    {
        $order = $this->placed([['size_id' => $this->large->id]]);
        $before = $order->items()->first()->getAttributes();
        $this->large->update(['name_ar' => 'عملاق', 'price' => 999, 'cost' => 5]);
        $this->large->delete();

        $this->assertSame($before, $order->items()->first()->getAttributes());
        $this->assertSame(450, Order::withMoney()->find($order->id)->total());
        $this->moveTo($order, OrderStatus::Cancelled); // and its piece goes back to the deleted size all the same
        $this->assertSame(1, $this->stock($this->large));
    }

    public function test_a_special_size_by_the_metre_is_priced_here(): void
    {
        $this->product->update(['discount_percent' => 50, 'custom_size' => ['on' => true, 'mode' => 'area', 'per' => 600, 'min' => 450, 'extra' => 20, 'max_l' => 200, 'lead' => 12]]);
        $line = fn ($l, $w) => ['custom_size' => ['length' => $l, 'width' => $w, 'color' => 'بيج', 'notes' => 'طرف مكشكش']];

        $this->order([$line(120, 150), $line(50, 50), $line(100.5, 100)])->assertCreated()
            ->assertJson(['items_total' => 1100 + 470 + 623, 'price_pending' => false, 'due_date' => Today::date()->addDays(12)->toDateString()]);
        $item = OrderItem::query()->first();
        $this->assertSame([1100, null, null, 'بيج'], [$item->unit_price, $item->unit_cost, $item->size_id, $item->colors]);
        $this->assertSame(['مقاس خاص (120 × 150 سم)', 'طرف مكشكش'], [$item->sizeLine(), $item->sizeNotes()]);

        $this->assertStringContainsString('الطول أكتر حاجة 200 سم', $this->order([$line(201, 100)])->assertUnprocessable()->json('message'));
        $this->order([$line(0, 100)])->assertUnprocessable();
        $this->order([['custom_size' => ['length' => 100]]])->assertUnprocessable();
    }

    public function test_a_special_size_on_request_waits_for_its_price(): void
    {
        $this->order([['custom_size' => ['length' => 90, 'width' => 90]]])->assertUnprocessable(); // off until it is switched on
        $this->product->update(['custom_size' => ['on' => true, 'mode' => 'quote']]);
        $order = $this->placed([['custom_size' => ['length' => 90, 'width' => 90]], ['size_id' => $this->small->id]]);

        $this->assertSame([true, 75], [$order->price_pending, (int) $order->deposit_due]);
        $item = $order->items()->orderBy('id')->first();
        $this->assertSame(['product', null], [$item->kind, $item->unit_price]);
        $this->actingAs($this->owner())->patchJson("/admin/orders/{$order->id}/items/{$item->id}", ['unit_price' => 850])->assertOk();
        $this->assertSame([false, 500], [$order->refresh()->price_pending, (int) $order->deposit_due]); // half of 850 + 150
    }

    public function test_the_owner_may_sell_a_stopped_size_but_not_one_that_ran_out(): void
    {
        $this->medium->update(['available' => false]);
        $place = fn (int $id) => app(OrderPlacer::class)->place(['customer' => ['name' => 'سلمى', 'phone' => '01012345678', 'governorate' => 'القاهرة'],
            'items' => [['kind' => 'product', 'product_id' => $this->product->id, 'qty' => 1, 'size_id' => $id]]], OrderSource::Whatsapp, $this->owner());

        $this->assertSame(300, $place($this->medium->id)->items()->first()->unit_price);
        $this->assertSame(2, $this->stock($this->medium));
        $this->large->update(['stock' => 0]);
        $this->expectException(ValidationException::class);
        $place($this->large->id);
    }

    public function test_tracking_says_the_size(): void
    {
        $order = $this->placed([['size_id' => $this->small->id], ['product_id' => 'bouquet-rose']]);
        $items = $this->postJson('/api/track', ['code' => $order->code, 'phone' => '01012345678'])->assertOk()->json('items');

        $this->assertSame(['ar' => 'صغير', 'en' => 'Small', 'dimsAr' => '25–30 × 15 سم', 'dimsEn' => '25–30 × 15 cm'], $items[0]['size']);
        $this->assertArrayNotHasKey('size', $items[1]);
    }

    public function test_a_long_note_on_a_cancel_is_kept_whole_beside_what_happened_to_the_stock(): void
    {
        $order = $this->placed([['size_id' => $this->large->id]]);
        $note = str_repeat('س', 255);
        app(\App\Services\OrderStatusChanger::class)->change($order, OrderStatus::Cancelled, null, $note);

        $notes = \App\Models\OrderEvent::where('order_id', $order->id)->where('status', OrderStatus::Cancelled->value)->orderBy('id')->pluck('note');
        $this->assertLessThanOrEqual(255, $notes->max(fn ($n) => mb_strlen($n)));
        $this->assertStringStartsWith($note, $notes->implode(''));
        $this->assertStringContainsString('رجع للمخزون', $notes->implode(''));
        $this->assertSame(1, $this->stock($this->large));
    }
}
