<?php

namespace Tests\Feature;

use App\Mail\ShopMails;
use App\Models\MailLog;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Support\Email;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email as Message;
use Tests\TestCase;

/** The order emails and «الميلات»: each switch, once per order, never in the way of an order, and nothing that was not asked for. */
class OrderMailsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('florea:import-catalog');
        $this->admin = User::factory()->create(['email' => 'owner@florea.test']);
    }

    private function place(?string $email = 'salma@gmail.com', array $customer = [], array $items = [['kind' => 'product', 'product_id' => 'bouquet-tulip', 'qty' => 1]]): TestResponse
    {
        return $this->postJson('/api/orders', [
            'client_ref' => (string) Str::uuid(),
            'customer' => ['name' => 'سلمى علي', 'phone' => '01012345678', 'governorate' => 'القاهرة'] + ($email === null ? [] : ['email' => $email]) + $customer,
            'items' => $items,
        ]);
    }

    private function existing(array $over = []): Order
    {
        $o = Order::factory()->create($over + ['code' => 'FL-0900', 'customer_name' => 'سلمى علي', 'email' => 'salma@gmail.com']);
        $o->items()->create(['kind' => 'product', 'product_id' => null, 'name_snapshot' => 'بوكيه', 'unit_price' => 500, 'qty' => 1]);

        return $o;
    }

    private function moveTo(Order $o, string $to): void
    {
        $this->actingAs($this->admin)->post("/admin/orders/{$o->id}/status", ['status' => $to])->assertSessionHasNoErrors();
    }

    private function switch(string $key, bool $on): void
    {
        $this->actingAs($this->admin)->putJson("/admin/mails/{$key}", ['on' => $on])->assertOk();
    }

    /** @return list<Message> what the array mailer was given */
    private function sent(): array
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()->map(fn (SentMessage $m) => $m->getOriginalMessage())->all();
    }

    /** @return list<string> "address: subject" */
    private function lines(): array
    {
        return array_map(fn (Message $m) => $m->getTo()[0]->getAddress().': '.$m->getSubject(), $this->sent());
    }

    private function breakMailer(string $why): void
    {
        Mail::extend('broken', fn () => new class($why) implements TransportInterface
        {
            public function __construct(private string $why) {}

            public function send($message, $envelope = null): ?SentMessage
            {
                throw new TransportException($this->why);
            }

            public function __toString(): string
            {
                return 'broken';
            }
        });
        config(['mail.mailers.broken' => ['transport' => 'broken'], 'mail.default' => 'broken']);
    }

    public function test_a_new_order_writes_to_the_customer_and_to_the_owner(): void
    {
        $code = $this->place()->assertCreated()->json('code');
        $this->assertSame(["salma@gmail.com: طلب {$code} وصلنا", "owner@florea.test: طلب جديد {$code} · 590 ج.م"], $this->lines());

        [$mine, $owners] = $this->sent();
        $this->assertSame('فلوريا', $mine->getFrom()[0]->getName());
        $this->assertStringContainsString('يا سلمى', $mine->getHtmlBody());
        $this->assertStringContainsString('/track.html?code='.$code, $mine->getHtmlBody());
        $this->assertStringContainsString($code, $mine->getTextBody());
        // the address was typed by whoever placed the order: nothing in it opens the order or tells who she is
        foreach (['01012345678', 'سلمى علي', 'القاهرة', '/admin'] as $private) {
            $this->assertStringNotContainsString($private, $mine->getHtmlBody().$mine->getTextBody());
        }
        $this->assertStringContainsString('01012345678', $owners->getHtmlBody());
        $this->assertStringContainsString('/admin/orders/'.Order::first()->id, $owners->getHtmlBody());
    }

    public function test_the_order_is_saved_the_same_without_an_email(): void
    {
        $this->place(null)->assertCreated(); // a page from before the field
        $this->place('')->assertCreated();
        $this->assertSame([null], Order::pluck('email')->unique()->all());
        $this->assertCount(2, $this->lines());
        $this->assertStringStartsWith('owner@florea.test', $this->lines()[0]);
        $this->moveTo(Order::first(), 'ready');
        $this->assertCount(2, $this->lines());
    }

    public function test_a_bad_address_is_dropped_and_never_refuses_an_order(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        foreach (['salma', 'a@b@c.com', "x@y.com\r\nBcc: all@z.com", 'Salma <s@gmail.com>', 'a@x.com,b@x.com', str_repeat('a', 200).'@x.com'] as $bad) {
            $this->place($bad)->assertCreated();
            $this->assertNull(Order::latest('id')->first()->email, $bad);
        }
        $body = ['client_ref' => (string) Str::uuid(), 'customer' => ['name' => 'سلمى', 'phone' => '01012345678', 'governorate' => 'القاهرة', 'email' => ['x']], 'items' => [['kind' => 'product', 'product_id' => 'bouquet-tulip', 'qty' => 1]]];
        $this->postJson('/api/orders', $body)->assertCreated();
        foreach ($this->sent() as $m) {
            $this->assertSame('owner@florea.test', $m->getTo()[0]->getAddress());
            $this->assertSame([], $m->getBcc());
        }
    }

    public function test_typed_text_cannot_travel_in_the_customers_email(): void
    {
        $spam = 'اكسب 5000 جنيه من http://evil.test';
        $this->place('victim@gmail.com', ['name' => "http://evil.test\r\nSubject: x", 'notes' => $spam], [
            ['kind' => 'product', 'product_id' => 'bouquet-tulip', 'qty' => 1, 'colors' => $spam, 'card_text' => $spam],
        ])->assertCreated();
        $mail = $this->sent()[0];
        $this->assertSame('victim@gmail.com', $mail->getTo()[0]->getAddress());
        $this->assertStringNotContainsString('evil', $mail->toString().$mail->getHtmlBody().$mail->getTextBody());
        $this->assertStringContainsString('طلبك وصلنا', $mail->getHtmlBody());
    }

    public function test_each_step_writes_its_own_email_once(): void
    {
        $o = $this->existing();
        foreach (['order_ready', 'order_delivered'] as $key) {
            $this->assertFalse(ShopMails::isOn($key)); // off until the owner wants them
            $this->switch($key, true);
        }
        foreach (['deposit_paid', 'in_progress', 'ready', 'shipped', 'ready', 'shipped', 'delivered', 'cancelled'] as $to) {
            $this->moveTo($o, $to);
        }
        $this->assertSame(array_map(fn ($w) => "salma@gmail.com: طلب FL-0900 {$w}", ['اتأكد', 'جاهز', 'اتشحن', 'اتسلّم', 'اتلغى']), $this->lines());
    }

    public function test_an_email_switched_off_is_not_sent_then_or_later(): void
    {
        $o = $this->existing();
        $this->switch('order_shipped', false);
        $this->switch('admin_new_order', false);
        $this->moveTo($o, 'shipped');
        $this->place()->assertCreated();
        $this->assertCount(1, $this->lines()); // only «وصلنا» of the new one

        $this->switch('order_shipped', true);
        $this->moveTo($o, 'ready');
        $this->moveTo($o, 'shipped');
        $this->assertCount(1, $this->lines());
        $this->assertSame(1, MailLog::count());
    }

    public function test_the_same_order_sent_twice_is_one_order_and_one_email(): void
    {
        $body = ['client_ref' => (string) Str::uuid(), 'customer' => ['name' => 'سلمى', 'phone' => '01012345678', 'governorate' => 'القاهرة', 'email' => 'salma@gmail.com'], 'items' => [['kind' => 'product', 'product_id' => 'bouquet-tulip', 'qty' => 1]]];
        $this->postJson('/api/orders', $body)->assertCreated();
        $this->postJson('/api/orders', $body)->assertOk();
        $this->assertCount(2, $this->lines());
    }

    public function test_a_mail_server_that_is_down_never_touches_the_order(): void
    {
        $this->breakMailer('Connection could not be established with host "mail.florea.test:465" for owner-secret-account');
        $this->place()->assertCreated();
        $o = Order::first();
        $this->moveTo($o, 'shipped');
        $this->assertSame('shipped', $o->fresh()->status->value);

        $this->assertSame(['failed'], MailLog::pluck('status')->unique()->all());
        $log = MailLog::first();
        $this->assertStringContainsString('ماقدرناش نوصل لسيرفر الميل', $log->error);
        $this->assertSame('sa***@gmail.com', $log->recipient);
        $this->assertStringNotContainsString('secret', MailLog::all()->toJson());
        $this->actingAs($this->admin)->get('/admin/mails')->assertOk()->assertSee('ماقدرناش نوصل لسيرفر الميل')->assertSee('فشل');

        // it never left, so when the server is back the same step sends it
        config(['mail.default' => 'array']);
        $this->moveTo($o, 'ready');
        $this->moveTo($o, 'shipped');
        $this->assertSame(["salma@gmail.com: طلب {$o->code} اتشحن"], $this->lines());
    }

    public function test_an_order_typed_in_the_dashboard(): void
    {
        $form = fn (string $email) => ['source' => 'whatsapp', 'customer' => ['name' => 'سلمى علي', 'phone' => '01012345678', 'governorate' => 'القاهرة', 'email' => $email],
            'items' => [['kind' => 'product', 'product_id' => 'bouquet-tulip', 'qty' => 1, 'unit_price' => 550]], 'shipping_fee' => 40, 'discount' => 0];
        $this->actingAs($this->admin)->post('/admin/orders', $form('salma@'))->assertSessionHasErrors('customer.email');
        $this->post('/admin/orders', $form('salma@gmail.com'))->assertSessionHasNoErrors();
        $o = Order::latest('id')->first();
        $this->assertSame(["salma@gmail.com: طلب {$o->code} وصلنا"], $this->lines()); // no «طلب جديد» to the one who typed it

        $this->get("/admin/orders/{$o->id}")->assertOk()->assertSee('salma@gmail.com');
        $details = ['customer_name' => 'سلمى علي', 'phone' => '01012345678', 'governorate' => 'القاهرة', 'due_date' => $o->due_date->toDateString(), 'shipping_fee' => 40, 'discount' => 0];
        $this->patch("/admin/orders/{$o->id}", $details + ['email' => 'new@gmail.com'])->assertSessionHasNoErrors();
        $this->assertSame('new@gmail.com', $o->fresh()->email);
        $this->patch("/admin/orders/{$o->id}", $details + ['email' => 'nope'])->assertSessionHasErrors('email');
        $this->patch("/admin/orders/{$o->id}", $details + ['email' => ''])->assertSessionHasNoErrors();
        $this->assertNull($o->fresh()->email);
    }

    public function test_the_email_is_never_said_outside_the_dashboard(): void
    {
        $res = $this->place();
        $this->assertStringNotContainsString('salma@gmail.com', $res->getContent());
        $track = $this->postJson('/api/track', ['code' => $res->json('code'), 'phone' => '01012345678'])->assertOk()->getContent();
        $this->assertStringNotContainsString('gmail', $track);

        $reg = $this->postJson('/api/account/register', ['name' => 'سلمى', 'phone' => '01012345678', 'password' => 'long-enough-1'])->assertCreated();
        $h = ['Authorization' => 'Bearer '.$reg->json('token')];
        $this->postJson('/api/account/orders/claim', ['codes' => [$res->json('code')]], $h)->assertOk();
        $list = $this->getJson('/api/account/orders', $h)->assertOk();
        $this->assertCount(1, $list->json('orders'));
        $this->assertStringNotContainsString('gmail', $list->getContent());
    }

    public function test_where_the_alerts_and_the_replies_go(): void
    {
        $this->actingAs($this->admin);
        $this->put('/admin/mails', ['alerts_to' => 'bad', 'reply_to' => "a@b.com\nBcc: x@y.com"])->assertSessionHasErrors(['alerts_to', 'reply_to']);
        $this->put('/admin/mails', ['alerts_to' => 'orders@florea.test', 'reply_to' => 'hello@florea.test'])->assertSessionHasNoErrors();
        $this->place();
        [$mine, $owners] = $this->sent();
        $this->assertSame('hello@florea.test', $mine->getReplyTo()[0]->getAddress());
        $this->assertSame('orders@florea.test', $owners->getTo()[0]->getAddress());
        $this->assertStringContainsString('رد على الميل ده', $mine->getHtmlBody());

        // the switches and the addresses are kept apart
        $this->switch('order_cancelled', false);
        $this->put('/admin/mails', ['alerts_to' => '', 'reply_to' => ''])->assertSessionHasNoErrors();
        $this->assertFalse(ShopMails::isOn('order_cancelled'));
        $this->assertSame('owner@florea.test', ShopMails::alertsTo());
        $this->assertNull(ShopMails::replyTo());
    }

    public function test_the_page_says_plainly_when_nothing_leaves(): void
    {
        $this->get('/admin/mails')->assertRedirect('/admin/login?next=%2Fadmin%2Fmails');
        $this->actingAs($this->admin)->get('/admin/more')->assertOk()->assertSee('/admin/mails')->assertSee('الميلات');
        config(['mail.default' => 'log']);
        $page = $this->get('/admin/mails')->assertOk()->assertSee('مابيوصلش لحد')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        foreach (ShopMails::MAILS as $mail) {
            $page->assertSee($mail['label'])->assertSee($mail['when']);
        }
        config(['mail.default' => 'smtp', 'mail.from.address' => 'hello@example.com']);
        $this->get('/admin/mails')->assertSee('عنوان المرسل مش مظبوط');
        config(['mail.from.address' => 'no-reply@floreahandmade.com']);
        $this->get('/admin/mails')->assertSee('الميل شغّال')->assertSee('no-reply@floreahandmade.com');
    }

    public function test_every_email_can_be_seen_before_it_is_sent(): void
    {
        $this->get('/admin/mails/order_received/preview')->assertRedirect();
        $this->actingAs($this->admin);
        foreach (array_keys(ShopMails::MAILS) as $key) {
            $own = $key === 'admin_unfinished' ? '/admin/unfinished' : (ShopMails::monthly($key) ? 'كود خصم' : 'FL-0042'); // who stopped half-way and the month's code are about no order
            $res = $this->get("/admin/mails/{$key}/preview")->assertOk()->assertSee($own);
            $this->assertStringContainsString("sandbox; default-src 'none'", (string) $res->headers->get('Content-Security-Policy'));
            $this->assertNotSame('', trim((string) ShopMails::sample($key)->render()));
        }
        $this->get('/admin/mails/nope/preview')->assertNotFound();
        $this->putJson('/admin/mails/nope', ['on' => true])->assertNotFound();
        $this->postJson('/admin/mails/nope/test')->assertNotFound();
        $this->assertSame([], $this->sent());
    }

    public function test_a_test_goes_only_to_the_one_who_pressed_the_button(): void
    {
        $second = User::factory()->create(['email' => 'second@florea.test']);
        $this->actingAs($second)->put('/admin/mails', ['alerts_to' => 'orders@florea.test']);
        $this->switch('order_shipped', false);
        $this->actingAs($second)->postJson('/admin/mails/order_shipped/test', ['to' => 'x@evil.test', 'email' => 'x@evil.test'])->assertOk();
        $this->postJson('/admin/mails/admin_new_order/test')->assertOk();
        $this->assertSame(['second@florea.test', 'second@florea.test'], array_map(fn (Message $m) => $m->getTo()[0]->getAddress(), $this->sent()));
        $this->assertStringStartsWith('تجربة: ', $this->sent()[0]->getSubject());
        $this->assertSame([true, true], MailLog::pluck('test')->all());
        $this->assertSame(0, DB::table('order_mails')->count());

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/admin/mails/order_shipped/test')->assertOk();
        }
        $this->postJson('/admin/mails/order_shipped/test')->assertStatus(429)->assertJsonStructure(['message']);
        $this->breakMailer('Expected response code "250" but got code "550"');
        $this->travel(2)->minutes();
        $this->postJson('/admin/mails/order_shipped/test')->assertStatus(422)->assertJsonPath('message', 'التجربة ماوصلتش: السيرفر رفض العنوان ده (550)');
    }

    public function test_the_log_forgets_after_ninety_days(): void
    {
        MailLog::create(['key' => 'order_received', 'recipient' => 'x***@y.z', 'status' => 'sent'])->forceFill(['created_at' => now()->subDays(91)])->save();
        MailLog::create(['key' => 'order_received', 'recipient' => 'k***@y.z', 'status' => 'sent'])->forceFill(['created_at' => now()->subDays(89)])->save();
        $this->place();
        $this->assertSame(['k***@y.z', 'sa***@gmail.com', 'ow***@florea.test'], MailLog::orderBy('id')->pluck('recipient')->all());
    }

    public function test_the_mask_keeps_the_address_unusable(): void
    {
        $this->assertSame(['sa***@gmail.com', 'a***@b.co', 'abcd' => 'ab***@x.y'], [Email::mask('salma@gmail.com'), Email::mask('a@b.co'), 'abcd' => Email::mask('abcd@x.y')]);
    }

    public function test_settings_saved_elsewhere_keep_the_mail_settings(): void
    {
        ShopMails::save(['alerts_to' => 'orders@florea.test', 'on' => ['order_ready' => true]]);
        Setting::current()->update(['whatsapp' => '201000000000']);
        $this->assertSame('orders@florea.test', ShopMails::alertsTo());
        $this->assertTrue(ShopMails::isOn('order_ready'));
        $this->assertStringNotContainsString('orders@florea.test', $this->getJson('/api/catalog')->assertOk()->getContent());
    }
}
