<?php

namespace Tests\Feature\Admin;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Reports\OrdersReport;
use App\Reports\Period;
use App\Reports\ProfitFigures;
use App\Services\OrderItemEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** «ضيف منتج», «بدّل المنتج» and «شيله من الطلب» on the order page. */
class OrderItemsTest extends TestCase
{
    use RefreshDatabase;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Setting::current()->update(['deposit_percent' => 50]);
        $this->actingAs(User::factory()->create());
        Product::factory()->create(['id' => 'tulip', 'name_ar' => 'بوكيه توليب', 'price' => 300, 'cost' => 100]);
        Product::factory()->create(['id' => 'lamp', 'name_ar' => 'أباجورة التوليب', 'price' => 500, 'discount_percent' => 10, 'cost' => 200, 'lead_days' => 60]);
        $this->order = Order::factory()->create(['code' => 'FL-0001', 'status' => 'deposit_paid', 'shipping_fee' => 50, 'discount' => 0, 'deposit_due' => 300, 'price_pending' => false]);
        $this->order->items()->create(['kind' => 'product', 'product_id' => 'tulip', 'name_snapshot' => 'بوكيه توليب', 'unit_price' => 300, 'unit_cost' => 100, 'qty' => 2, 'colors' => 'وردي وكريمي', 'card_text' => 'كل سنة وإنتي طيبة', 'photo_path' => 'pending/a.jpg']);
        Payment::create(['order_id' => $this->order->id, 'amount' => 300, 'kind' => 'deposit', 'method' => 'كاش', 'paid_at' => now()]);
    }

    private function send(string $method, ?int $item = null, array $over = []): TestResponse
    {
        return $this->json($method, "/admin/orders/{$this->order->id}/items".($item ? "/{$item}" : ''), $over + ['seen' => OrderItemEditor::stamp($this->order), 'kind' => 'product', 'product_id' => 'lamp', 'unit_price' => 450, 'qty' => 1]);
    }

    private function fresh(): Order
    {
        return Order::query()->withMoney()->findOrFail($this->order->id);
    }

    private function history(): string
    {
        return $this->order->events()->orderBy('id')->pluck('note')->implode("\n");
    }

    public function test_another_product_takes_the_place_of_one(): void
    {
        $item = $this->order->items()->first();
        $this->send('PUT', $item->id, ['unit_price' => '٤٥٠', 'card_text' => 'كل سنة وإنتي طيبة'])->assertOk()->assertJson(['message' => 'اتبدّل المنتج. الباقي على العميل ٢٠٠ ج.م']);

        $item->refresh();
        $this->assertSame(['lamp', 'أباجورة التوليب', 450, 200, 1, null, 'كل سنة وإنتي طيبة', 'pending/a.jpg'], [$item->product_id, $item->name_snapshot, $item->unit_price, $item->unit_cost, $item->qty, $item->colors, $item->card_text, $item->photo_path]);
        $o = $this->fresh();
        $this->assertSame([500, 300, 200, 225], [$o->total(), (int) $o->paid, $o->balance(), $o->deposit_due]); // the untouched deposit follows the rule
        $this->assertSame(1, $o->payments()->count());
        $this->assertStringContainsString('اتبدّل «بوكيه توليب» × ٢ (٣٠٠ ج.م للواحدة) بـ «أباجورة التوليب» × ١ (٤٥٠ ج.م للواحدة). الإجمالي بقى ٥٠٠ ج.م بدل ٦٥٠ ج.م', $this->history());
        $this->assertStringContainsString('اللي كان مكتوب على «بوكيه توليب»: الألوان: وردي وكريمي', $this->history());
        $this->assertStringNotContainsString('كلام الكارت', $this->history()); // it moved to the new piece
        Mail::assertNothingOutgoing();

        // the reports sell what the order says now
        $profit = new ProfitFigures(Period::of('all'));
        $this->assertSame([250, 500], [ProfitFigures::profit($profit->totals), array_column(OrdersReport::make(Period::of('all'), [])->figures, 'value', 'label')['المبيعات']]);
    }

    public function test_a_smaller_order_says_what_was_paid_too_much_and_keeps_the_payment(): void
    {
        $this->send('PUT', $this->order->items()->first()->id, ['unit_price' => 100])->assertOk()->assertJson(['message' => 'اتبدّل المنتج. المدفوع أكتر من الإجمالي بـ ١٥٠ ج.م']);
        $this->assertSame([150, 300], [$this->fresh()->overpaid(), (int) $this->fresh()->paid]);
    }

    public function test_the_old_customisation_is_kept_word_for_word_however_long(): void
    {
        $item = $this->order->items()->first();
        $card = str_repeat('كلام طويل ', 19).'آخره';
        $item->update(['kind' => 'custom', 'product_id' => null, 'name_snapshot' => 'هدية مخصوصة: '.str_repeat('و', 200), 'colors' => null, 'card_text' => $card, 'spec' => ['colors' => ['أبيض', 'ذهبي'], 'occ' => 'خطوبة', 'text' => str_repeat('و', 200)]]);
        $this->send('PUT', $item->id, ['card_text' => 'كارت جديد'])->assertOk();

        $all = $this->order->events()->orderBy('id')->pluck('note')->implode('');
        foreach ([$card, 'أبيض، ذهبي', 'المناسبة: خطوبة', str_repeat('و', 200)] as $kept) {
            $this->assertStringContainsString($kept, $all);
        }
        $this->assertLessThanOrEqual(255, $this->order->events()->pluck('note')->max(fn ($n) => mb_strlen($n)));
        $this->assertNull($item->refresh()->spec);
    }

    public function test_a_product_and_a_custom_gift_are_added(): void
    {
        $this->send('POST', over: ['qty' => 2, 'colors' => 'أبيض'])->assertOk();
        $this->assertSame([1550, 750], [$this->fresh()->total(), $this->fresh()->deposit_due]);

        $this->send('POST', over: ['kind' => 'custom', 'text' => 'برواز بصورة', 'unit_price' => null])->assertOk()->assertJson(['message' => 'اتضاف للطلب. الإجمالي لسه هيتحدد']);
        $custom = $this->order->items()->orderByDesc('id')->first();
        $this->assertSame(['custom', 'هدية مخصوصة: برواز بصورة', 'برواز بصورة', null, null], [$custom->kind, $custom->name_snapshot, $custom->spec['text'], $custom->unit_price, $custom->unit_cost]);
        $this->assertTrue($this->fresh()->price_pending);

        // out it goes, and the price is known again
        $this->send('DELETE', $custom->id)->assertOk();
        $this->assertSame([false, 1550, 750], [$this->fresh()->price_pending, $this->fresh()->total(), $this->fresh()->deposit_due]);
    }

    public function test_a_typed_deposit_stays(): void
    {
        $this->order->update(['deposit_due' => 120]);
        $this->send('POST')->assertOk();
        $this->assertSame(120, $this->fresh()->deposit_due);
    }

    public function test_one_is_taken_out_and_the_last_one_stays(): void
    {
        $item = $this->order->items()->first();
        $this->send('DELETE', $item->id)->assertStatus(422)->assertJsonValidationErrors(['item' => 'لازم يفضل منتج واحد على الأقل']);
        $this->send('POST')->assertOk();
        $this->send('DELETE', $item->id)->assertOk();
        $this->assertSame(['lamp'], $this->order->items()->pluck('product_id')->all());
        $this->assertSame(500, $this->fresh()->total());
        $this->assertStringContainsString('الألوان: وردي وكريمي · كلام الكارت: كل سنة وإنتي طيبة · كان معاه صورة من العميل', $this->history());
    }

    public function test_only_before_shipping(): void
    {
        $item = $this->order->items()->first();
        foreach (['new', 'deposit_paid', 'in_progress', 'ready'] as $status) {
            $this->order->update(['status' => $status]);
            $this->send('POST')->assertOk();
        }
        $before = [$this->order->items()->count(), $this->order->events()->count()];
        foreach (['shipped', 'delivered', 'cancelled'] as $status) {
            $this->order->update(['status' => $status]);
            foreach ([['POST', null], ['PUT', $item->id], ['DELETE', $item->id]] as [$method, $id]) {
                $this->send($method, $id)->assertStatus(422)->assertJsonValidationErrors(['item' => 'قبل الشحن بس']);
            }
            $this->get("/admin/orders/{$this->order->id}")->assertOk()->assertSee('قبل الشحن بس')->assertDontSee('data-item-add', false)->assertDontSee('id="item-dlg"', false);
        }
        $this->assertSame($before, [$this->order->items()->count(), $this->order->events()->count()]);
    }

    public function test_an_order_with_a_family_code_is_refused(): void
    {
        $this->order->update(['family_discount' => 60]);
        $this->order->familyRedemption()->create(['iss' => 'sumu', 'jti' => 'x1', 'offer_id' => 1, 'rev' => 1, 'amount' => 60]);
        foreach ([['POST', null], ['PUT', $this->order->items()->first()->id]] as [$method, $id]) {
            $this->send($method, $id)->assertStatus(422)->assertJsonValidationErrors(['item' => 'كود من عائلة المتاجر']);
        }
        $this->get("/admin/orders/{$this->order->id}")->assertOk()->assertSee('كود من عائلة المتاجر، والخصم', false)->assertDontSee('data-item-add', false);
    }

    public function test_a_discount_the_new_total_cannot_carry_changes_nothing(): void
    {
        $this->order->update(['discount' => 400]);
        $this->send('PUT', $this->order->items()->first()->id, ['unit_price' => 100])->assertStatus(422)->assertJsonValidationErrors('discount');
        $this->assertSame(['tulip', 0], [$this->order->items()->first()->product_id, $this->order->events()->count()]);
    }

    public function test_a_form_sent_twice_or_from_an_old_page_does_nothing(): void
    {
        $seen = OrderItemEditor::stamp($this->order);
        $this->send('POST', over: ['seen' => $seen])->assertOk();
        $this->send('POST', over: ['seen' => $seen])->assertStatus(422)->assertJsonValidationErrors(['item' => 'حدّث الصفحة']);
        $this->assertSame(2, $this->order->items()->count());
    }

    public function test_what_does_not_fit_is_refused(): void
    {
        $item = $this->order->items()->first();
        $this->send('PUT', $item->id, ['product_id' => 'tulip'])->assertStatus(422)->assertJsonValidationErrors(['product_id' => 'نفس المنتج']);
        $this->send('POST', over: ['qty' => 21])->assertJsonValidationErrors('qty');
        $this->send('POST', over: ['unit_price' => ''])->assertJsonValidationErrors('unit_price');
        $this->send('POST', over: ['kind' => 'custom'])->assertJsonValidationErrors('text');
        Product::find('lamp')->delete();
        $this->send('POST')->assertJsonValidationErrors('product_id');

        $other = Order::factory()->create(['code' => 'FL-0002']);
        $theirs = $other->items()->create(['kind' => 'product', 'name_snapshot' => 'تاني', 'unit_price' => 10, 'qty' => 1]);
        $this->send('PUT', $theirs->id, ['kind' => 'custom', 'text' => 'x'])->assertNotFound();
        $this->send('DELETE', $theirs->id)->assertNotFound();
        $this->assertSame(1, $other->items()->count());
    }

    public function test_no_more_than_twenty(): void
    {
        for ($i = 0; $i < 19; $i++) {
            $this->order->items()->create(['kind' => 'custom', 'name_snapshot' => 'بند', 'unit_price' => 1, 'qty' => 1]);
        }
        $this->send('POST')->assertStatus(422)->assertJsonValidationErrors('kind');
    }

    public function test_a_guest_changes_nothing(): void
    {
        auth()->logout();
        $this->send('POST')->assertUnauthorized();
        $this->assertSame(1, $this->order->items()->count());
    }

    public function test_the_page_gives_the_price_after_the_discount_and_never_the_cost(): void
    {
        $html = $this->get("/admin/orders/{$this->order->id}")->assertOk()->assertSee('بدّل المنتج')->assertDontSee('data-item-remove', false)->getContent(); // the only piece
        preg_match('~id="order-items">(.*?)</script>~s', $html, $m);
        $boot = json_decode($m[1], true);
        $lamp = collect($boot['products'])->firstWhere('id', 'lamp');
        $this->assertSame([450, 500], [$lamp['price'], $lamp['was']]);
        $this->assertSame(['items' => 600, 'other' => 50, 'paid' => 300], $boot['money']);
        $this->assertStringNotContainsString('cost', $m[1]);
    }

    public function test_a_new_price_or_quantity_is_written_in_the_history(): void
    {
        $item = $this->order->items()->first();
        $this->patchJson("/admin/orders/{$this->order->id}/items/{$item->id}", ['unit_price' => 280, 'qty' => 3, 'colors' => 'وردي وكريمي'])->assertOk();
        $this->assertStringContainsString('السعر بقى ٢٨٠ ج.م بدل ٣٠٠ ج.م', $this->history());
        $this->assertStringContainsString('الكمية بقت ٣ بدل ٢', $this->history());
        $n = $this->order->events()->count();
        $this->patchJson("/admin/orders/{$this->order->id}/items/{$item->id}", ['unit_price' => 280, 'qty' => 3])->assertOk();
        $this->assertSame($n, $this->order->events()->count());
    }

    public function test_an_edit_form_opened_before_the_piece_changed_writes_nothing(): void
    {
        $item = $this->order->items()->first();
        $url = "/admin/orders/{$this->order->id}/items/{$item->id}";
        preg_match('~items/'.$item->id.'" data-ajax.*?name="seen" value="(\w{40})"~s', $this->get("/admin/orders/{$this->order->id}")->getContent(), $m);
        $old = ['seen' => $m[1], 'unit_price' => 300, 'unit_cost' => 100, 'qty' => 3, 'colors' => 'وردي وكريمي'];

        // the page just opened saves
        $this->patchJson($url, $old)->assertOk();
        $old['seen'] = OrderItemEditor::itemStamp($item->refresh());

        // the phone puts the lamp in its place, and the laptop still has the tulip's form
        $this->send('PUT', $item->id)->assertOk();
        $this->patchJson($url, $old)->assertStatus(422)->assertJsonValidationErrors(['item' => 'حدّث الصفحة']);
        $item->refresh();
        $this->assertSame(['lamp', 450, 200, 1, null], [$item->product_id, $item->unit_price, $item->unit_cost, $item->qty, $item->colors]);

        // and when it was taken out
        $this->send('POST')->assertOk();
        $this->send('DELETE', $item->id)->assertOk();
        $this->patchJson($url, $old)->assertStatus(422)->assertJsonValidationErrors(['item' => 'اتشال من الطلب']);
    }

    public function test_the_history_gives_no_old_total_when_there_was_none(): void
    {
        $item = $this->order->items()->first();
        $item->update(['unit_price' => null]);
        $this->order->update(['price_pending' => true]);
        $this->send('PUT', $item->id)->assertOk();
        $this->assertStringContainsString('الإجمالي بقى ٥٠٠ ج.م', $this->history());
        $this->assertStringNotContainsString('ج.م بدل', $this->history());
    }

    public function test_a_typed_deposit_is_never_above_the_new_total(): void
    {
        $this->order->update(['deposit_due' => 500]);
        $this->send('PUT', $this->order->items()->first()->id, ['unit_price' => 100])->assertOk();
        $this->assertSame([150, 150], [$this->fresh()->total(), $this->fresh()->deposit_due]);
    }
}
