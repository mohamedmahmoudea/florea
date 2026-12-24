<?php

namespace Tests\Feature\Monthly;

use App\Models\MonthlyMail;
use App\Models\Setting;
use App\Models\User;
use App\Reports\Datasets;
use App\Reports\Period;
use App\Support\MonthlyCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** «المزيد ← كود الخصم الشهري». */
class DashboardTest extends TestCase
{
    use MonthlyFixtures, RefreshDatabase;

    private function form(array $over = []): array
    {
        return array_replace_recursive(['enabled' => '1', 'amount' => '25', 'min_subtotal' => '', 'months' => [], 'popup' => ['on' => '1', 'repeat_days' => '7', 'members' => '1', 'mobile' => '1', 'desktop' => '1'],
            'mail' => ['reminder' => '1', 'days' => '7', 'hour' => '10']], $over);
    }

    private function saved(): array
    {
        return MonthlyCode::normalize(Setting::current()->monthly);
    }

    public function test_only_the_owner_opens_it_and_it_starts_off(): void
    {
        $this->get('/admin/monthly')->assertRedirect();
        $this->put('/admin/monthly', $this->form())->assertRedirect();
        $this->assertFalse($this->saved()['enabled']);

        $this->actingAs(User::factory()->create());
        $this->get('/admin/more')->assertOk()->assertSee('كود الخصم الشهري');
        $this->get('/admin/monthly')->assertOk()->assertSeeInOrder(['التشغيل والقيمة', 'الشهور الجاية', 'النافذة عند فتح الموقع', 'التذكير بالميل', 'التذكير وصل لمين', 'مين استخدمه'])->assertSee('DECEMBER');
    }

    public function test_it_saves_the_value_the_months_the_window_and_the_mail(): void
    {
        $this->actingAs(User::factory()->create());
        $this->put('/admin/monthly', $this->form(['min_subtotal' => '300', 'months' => ['2027-02' => ['code' => 'love-27', 'amount' => '50', 'min_subtotal' => '', 'off' => ''], '2027-03' => ['off' => '1'], '2025-01' => ['amount' => '9'], '2029-01' => ['amount' => '9']],
            'popup' => ['members' => '0', 'repeat_days' => '3'], 'mail' => ['days' => '5', 'hour' => '18', 'last' => '1']]))->assertSessionHasNoErrors();
        $s = $this->saved();
        $this->assertSame([true, 25, 300], [$s['enabled'], $s['amount'], $s['min_subtotal']]);
        $this->assertSame(['2027-02' => ['code' => 'LOVE-27', 'amount' => 50], '2027-03' => ['off' => true]], $s['months']);
        $this->assertSame([true, 3, false], [$s['popup']['on'], $s['popup']['repeat_days'], $s['popup']['members']]);
        $this->assertSame([5, 18, false, true], [$s['mail']['days'], $s['mail']['hour'], $s['mail']['start'], $s['mail']['last']]);
        $this->get('/admin/monthly')->assertOk()->assertSee('LOVE-27');
    }

    public function test_it_says_what_is_wrong_and_saves_nothing(): void
    {
        $this->actingAs(User::factory()->create());
        foreach ([['amount' => '0'], ['amount' => ''], ['amount' => 'x'], ['min_subtotal' => '-1'], ['popup' => ['repeat_days' => '31']], ['mail' => ['days' => '21']], ['mail' => ['hour' => '7']],
            ['months' => ['2027-02' => ['code' => 'خصم']]], ['months' => ['2027-02' => ['code' => 'AB']]], ['months' => ['2027-02' => ['amount' => '0']]]] as $bad) {
            $this->put('/admin/monthly', $this->form($bad))->assertSessionHasErrors();
            session()->flush();
            $this->actingAs(User::first());
        }
        $this->assertFalse($this->saved()['enabled']);
    }

    public function test_it_tells_who_got_the_reminder_and_sends_again_what_failed(): void
    {
        $this->on();
        $sent = $this->customer(['name' => 'هدى سمير', 'email' => 'hoda@gmail.com']);
        $failed = $this->customer(['name' => 'منى حسن', 'email' => 'mona@gmail.com']);
        $this->customer(['name' => 'ريم عادل']);
        $this->customer(['name' => 'نور فؤاد', 'email' => 'nour@gmail.com', 'reminder_off_at' => now()]);
        $used = $this->customer(['name' => 'ليلى كريم']);
        $order = $this->placed($this->order($used));
        $this->at('2026-12-26 12:00');
        MonthlyMail::create(['customer_id' => $sent->id, 'month' => '2026-12', 'kind' => 'reminder', 'status' => 'sent', 'email' => 'hoda@gmail.com', 'tried_at' => now(), 'sent_at' => now()]);
        $row = MonthlyMail::create(['customer_id' => $failed->id, 'month' => '2026-12', 'kind' => 'reminder', 'status' => 'failed', 'email' => 'mona@gmail.com', 'error' => 'العنوان مرفوض', 'tried_at' => now()]);

        $this->actingAs(User::factory()->create());
        $this->get('/admin/monthly')->assertOk()->assertSee(['هدى سمير', 'hoda@gmail.com', 'العنوان مرفوض', 'ابعت تاني', 'ريم عادل', $order->code])->assertDontSee('وصلت');
        $this->get('/admin/monthly?state=failed')->assertOk()->assertSee('منى حسن')->assertDontSee('هدى سمير');
        $this->get('/admin/monthly?state=no_email')->assertOk()->assertSee('ريم عادل')->assertDontSee('منى حسن');
        $this->get('/admin/monthly?state=xx&month=1999-01&kind=zz&who=99')->assertOk();

        $this->postJson("/admin/monthly/mails/{$row->id}/again")->assertOk();
        $this->assertSame('sent', $row->fresh()->status);
        $this->postJson("/admin/monthly/mails/{$row->id}/again")->assertStatus(409);
        $this->postJson('/admin/monthly/mails/9999/again')->assertStatus(409);
    }

    public function test_the_two_reports_hold_the_same_people(): void
    {
        $this->on();
        $c = $this->customer(['name' => 'ليلى كريم', 'email' => 'laila@gmail.com']);
        $o = $this->placed($this->order($c));
        $this->customer(['name' => 'ريم عادل']);
        $this->actingAs(User::factory()->create());
        $this->get('/admin/data')->assertOk()->assertSee(['كود الشهر']);
        foreach (['monthly-used', 'monthly-mails'] as $key) {
            foreach (['pdf', 'xlsx'] as $format) {
                $this->get("/admin/data/{$key}?format={$format}&period=all")->assertOk();
            }
        }
        $used = Datasets::make('monthly-used', Period::of('all'));
        $this->assertStringContainsString($o->code, json_encode($used->sections, JSON_UNESCAPED_UNICODE));
    }

    public function test_the_mails_page_shows_them_and_sends_nobody_to_the_wrong_switch(): void
    {
        $this->on();
        $this->actingAs(User::factory()->create());
        $this->get('/admin/mails')->assertOk()->assertSee('تذكير كود الشهر');
        foreach (['monthly_reminder', 'monthly_start', 'monthly_last'] as $key) {
            $this->get("/admin/mails/{$key}/preview")->assertOk()->assertSee('DECEMBER');
        }
    }
}
