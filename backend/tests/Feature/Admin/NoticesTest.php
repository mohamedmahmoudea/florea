<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderSource;
use App\Mail\OrderMail;
use App\Mail\ShopMails;
use App\Mail\UnfinishedMail;
use App\Models\MailLog;
use App\Models\Order;
use App\Models\StaffNotice;
use App\Models\UnfinishedForm;
use App\Models\User;
use App\Support\Notices;
use App\Support\Unfinished;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The bell: what goes in it, reading it, and which of it is mailed too. */
class NoticesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('florea:import-catalog');
        $this->owner = User::factory()->create(['email' => 'owner@example.com']);
        config(['mail.default' => 'smtp']);
        Mail::fake();
    }

    private function place(string $phone = '01000000001'): Order
    {
        $this->postJson('/api/orders', [
            'client_ref' => (string) Str::uuid(), 'customer' => ['name' => 'منى تجربة', 'phone' => $phone, 'governorate' => 'القاهرة'],
            'items' => [['kind' => 'product', 'product_id' => 'bouquet-tulip', 'qty' => 1]],
        ])->assertCreated();

        return Order::latest('id')->firstOrFail();
    }

    private function quiet(string $phone, array $data = []): UnfinishedForm
    {
        return UnfinishedForm::create($data + ['visitor' => $phone, 'stage' => 'checkout', 'name' => 'سارة', 'phone' => $phone, 'typed_at' => now()->subHour()]);
    }

    private function turnOn(string $mail): void
    {
        $this->actingAs($this->owner)->putJson('/admin/mails/'.$mail, ['on' => true])->assertOk();
    }

    private function sweep(): void
    {
        Cache::flush();
        Unfinished::sweep();
    }

    public function test_a_new_order_rings_opens_and_is_read(): void
    {
        $order = $this->place();
        $this->actingAs($this->owner)->getJson('/admin/badge')->assertJsonPath('notices', 1);
        $notice = $this->getJson('/admin/notices')->assertOk()->assertJsonPath('count', 1)->assertJsonPath('items.0.title', 'طلب جديد')->assertJsonPath('items.0.read', false)->json('items.0');
        $this->assertStringContainsString($order->code, $notice['text']);
        $this->assertStringContainsString('منى تجربة', $notice['text']);
        $this->post('/admin/notices/'.$notice['id'])->assertRedirect('/admin/orders/'.$order->id);
        $this->getJson('/admin/notices')->assertJsonPath('count', 0)->assertJsonPath('items.0.read', true);

        $this->place('01100000001');
        $this->postJson('/admin/notices/read')->assertJsonPath('count', 0)->assertJsonCount(2, 'items');

        // the list on the screen can be older than what is left of it
        $this->from(url('/admin/orders'))->post('/admin/notices/999')->assertRedirect('/admin/orders')->assertSessionHas('error');
        $this->get('/admin/orders')->assertSee('الإشعار ده مبقاش موجود');
    }

    public function test_a_guest_gets_nothing(): void
    {
        $this->place();
        $this->getJson('/admin/notices')->assertUnauthorized();
        $this->postJson('/admin/notices/read')->assertUnauthorized();
        $this->assertSame(1, Notices::count());
    }

    public function test_an_order_typed_in_the_dashboard_is_no_news(): void
    {
        Order::factory()->create(['source' => OrderSource::Whatsapp]);
        $this->assertSame(0, StaffNotice::count());
    }

    public function test_cancelling_is_listed_once_and_already_read_by_the_one_who_did_it(): void
    {
        $order = $this->place();
        $this->actingAs($this->owner);
        $order->update(['status' => 'cancelled']);
        $order->update(['status' => 'new']);
        $order->update(['status' => 'cancelled']);

        $this->assertSame(1, StaffNotice::where('type', 'cancelled')->count());
        $this->assertSame(1, Notices::count()); // the order itself; the cancelling was her own click
        $order->delete();
        $this->assertSame(0, StaffNotice::count());
    }

    public function test_a_broken_mail_server_is_one_line_a_day_and_never_a_mail(): void
    {
        $row = ['key' => 'admin_new_order', 'recipient' => 'a***@example.com', 'status' => 'failed', 'error' => 'السيرفر مش بيرد'];
        MailLog::create($row);
        MailLog::create($row);
        MailLog::create(['test' => true] + $row);
        MailLog::create(['status' => 'sent', 'error' => null] + $row);
        $this->assertSame(1, StaffNotice::where('type', 'mail_failed')->count());
        $this->assertSame(1, Notices::count());
        Mail::assertNothingSent();
        $this->actingAs($this->owner)->post('/admin/notices/'.StaffNotice::sole()->id)->assertRedirect('/admin/mails?log=failed#h-log');
    }

    public function test_who_did_not_finish_rings_once_and_is_not_mailed_until_it_is_turned_on(): void
    {
        $this->quiet('01000000001');
        $this->quiet('01100000001', ['typed_at' => now()->subMinutes(10)]);
        $this->sweep();
        $this->sweep();
        $this->assertSame(1, StaffNotice::where('type', 'unfinished')->count());
        Mail::assertNotSent(UnfinishedMail::class);

        $this->turnOn('admin_unfinished');
        $this->travel(25)->minutes();
        $this->quiet('01200000001');
        $this->sweep();
        $this->sweep();
        $this->assertSame(3, StaffNotice::where('type', 'unfinished')->count());
        Mail::assertSent(UnfinishedMail::class, 1);
        Mail::assertSent(UnfinishedMail::class, fn (UnfinishedMail $m) => $m->forms->count() === 2 && $m->hasTo('owner@example.com'));
    }

    public function test_the_sweep_waits_between_two_visits_and_a_visit_runs_it(): void
    {
        $this->sweep();
        $this->quiet('01000000001');
        $this->getJson('/api/catalog')->assertOk();
        $this->assertSame(0, StaffNotice::count());
        $this->travel(6)->minutes();
        $this->getJson('/api/catalog')->assertOk();
        $this->assertSame(1, StaffNotice::count());
    }

    public function test_old_notices_are_deleted(): void
    {
        $this->place();
        $this->travel(31)->days();
        $this->sweep();
        $this->assertSame(0, StaffNotice::count());
    }

    public function test_a_cancelled_order_is_mailed_to_the_owner_only_when_it_is_turned_on(): void
    {
        $team = fn (OrderMail $m) => $m->hasTo('owner@example.com') && str_contains((string) $m->envelope()->subject, 'اتلغى');
        $this->actingAs($this->owner);
        $this->post('/admin/orders/'.$this->place()->id.'/status', ['status' => 'cancelled'])->assertSessionHasNoErrors();
        Mail::assertNotSent(OrderMail::class, $team);

        $this->turnOn('admin_cancelled');
        $this->post('/admin/orders/'.$this->place('01100000001')->id.'/status', ['status' => 'cancelled'])->assertSessionHasNoErrors();
        Mail::assertSent(OrderMail::class, $team);
    }

    public function test_the_mails_page_shows_and_turns_the_owners_mails(): void
    {
        $this->actingAs($this->owner);
        $this->assertTrue(ShopMails::isOn('admin_new_order'));
        $this->get('/admin/mails')->assertOk()->assertSee('ميل وجرس')->assertSee('جرس بس')->assertSee('كله بيظهر في الجرس فوق');
        foreach (['admin_unfinished', 'admin_cancelled'] as $key) {
            $this->assertFalse(ShopMails::isOn($key));
            $this->get("/admin/mails/{$key}/preview")->assertOk();
            $this->putJson("/admin/mails/{$key}", ['on' => true])->assertOk();
            $this->assertTrue(ShopMails::isOn($key));
        }
        $this->assertStringContainsString('/admin/unfinished', UnfinishedMail::sample()->render());
    }
}
