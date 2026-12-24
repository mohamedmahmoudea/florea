<?php

namespace Tests\Feature\Monthly;

use App\Mail\MonthlyCodeMail;
use App\Models\Customer;
use App\Models\MonthlyMail;
use App\Models\MonthlyRedemption;
use App\Models\Order;
use App\Models\Setting;
use App\Services\Monthly\MonthlyMailer;
use App\Services\Monthly\MonthlyReach;
use App\Support\MonthlyCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Tests\TestCase;

/** The emails about the month's code: who gets one, when, once, and how he stops them. */
class MailsTest extends TestCase
{
    use MonthlyFixtures, RefreshDatabase;

    /** A mail server that is set up, and only writes down what it is given. */
    protected function catchMails(): void
    {
        config(['mail.mailers.catch' => ['transport' => 'array'], 'mail.default' => 'catch', 'mail.from.address' => 'shop@florea.test']);
    }

    private function run_(int $limit = 10): int
    {
        return app(MonthlyMailer::class)->run($limit);
    }

    private function mailed(string $email = 'salma@gmail.com', array $over = []): Customer
    {
        return $this->customer($over + ['email' => $email]);
    }

    /** @return list<string> */
    private function sentTo(): array
    {
        return collect(Mail::mailer()->getSymfonyTransport()->messages())->map(fn ($m) => $m->getOriginalMessage()->getTo()[0]->getAddress())->all();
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

    public function test_the_reminder_goes_once_in_the_last_week_between_its_hour_and_nine(): void
    {
        $this->catchMails();
        $this->on();
        $this->mailed();
        foreach (['2026-12-15 12:00' => 0, '2026-12-23 20:00' => 0, '2026-12-24 09:59' => 0, '2026-12-24 21:00' => 0, '2026-12-24 10:00' => 1, '2026-12-24 10:01' => 0, '2026-12-30 12:00' => 0] as $at => $n) {
            $this->at($at);
            $this->assertSame($n, $this->run_(), $at);
        }
        $this->assertSame(['salma@gmail.com'], $this->sentTo());
        $row = MonthlyMail::sole();
        $this->assertSame(['reminder', 'sent', '2026-12', 'salma@gmail.com'], [$row->kind, $row->status, $row->month, $row->email]);
        $this->at('2027-01-26 10:00');
        $this->assertSame(1, $this->run_()); // and once in the next
    }

    public function test_a_day_missed_is_caught_up_before_the_month_ends(): void
    {
        $this->catchMails();
        $this->on();
        $this->mailed();
        $this->at('2026-12-31 20:30');
        $this->assertSame(1, $this->run_());
        $this->assertStringContainsString('النهارده آخر يوم', Mail::mailer()->getSymfonyTransport()->messages()[0]->getOriginalMessage()->getHtmlBody());
    }

    public function test_who_gets_none(): void
    {
        $this->catchMails();
        $this->on();
        $this->at('2026-12-26 12:00');
        $this->customer(['email' => null]);
        $this->mailed('stopped@gmail.com', ['reminder_off_at' => now()]);
        $this->mailed('new@gmail.com', ['created_at' => now()->subHours(23)]);
        $used = $this->mailed('used@gmail.com');
        MonthlyRedemption::create(['customer_id' => $used->id, 'month' => '2026-12', 'order_id' => Order::factory()->create()->id, 'amount' => 20]);
        $this->assertSame(0, $this->run_());
        $this->assertSame(0, MonthlyMail::count());
        $this->at('2026-12-26 13:01');
        $this->assertSame(1, $this->run_()); // a day old now
        $this->assertSame(['new@gmail.com'], $this->sentTo());
    }

    public function test_an_address_typed_in_an_order_is_never_written_to(): void
    {
        $this->catchMails();
        $this->on();
        $c = $this->customer();
        $this->placed($this->order($c, null, 1, ['customer' => ['name' => 'سلمى علي', 'phone' => '01012345678', 'governorate' => 'القاهرة', 'email' => 'order@gmail.com']]));
        $before = count($this->sentTo());
        $this->at('2026-12-26 12:00');
        $this->assertSame(0, $this->run_());
        $this->assertNull($c->fresh()->email);
        $this->getJson('/api/account/monthly', $h = $this->auth($c))->assertJsonPath('monthly.suggested', 'order@gmail.com')->assertJsonPath('monthly.email', null);
        $this->assertSame(1, MonthlyReach::counts('2026-12')['no_email']);

        $this->putJson('/api/account/reminder', ['email' => 'order@gmail.com'], $h)->assertOk()->assertJsonPath('monthly.email', 'order@gmail.com')->assertJsonPath('monthly.suggested', null);
        $this->assertSame(1, $this->run_());
        $this->assertCount($before + 1, $this->sentTo());
    }

    public function test_the_other_two_are_off_until_switched_on_and_one_kind_goes_at_a_time(): void
    {
        $this->catchMails();
        $this->on();
        $this->mailed();
        $this->at('2027-01-01 10:00');
        $this->assertSame(0, $this->run_());
        $this->on(['mail' => ['start' => true, 'last' => true]]);
        $this->assertSame(1, $this->run_());
        $this->at('2027-01-31 10:00');
        $this->assertSame(1, $this->run_());
        $this->assertSame(0, $this->run_());
        $this->assertSame(['start', 'last'], MonthlyMail::orderBy('id')->pluck('kind')->all());

        $this->on(['mail' => ['start' => true, 'reminder' => false]]);
        $this->mailed('late@gmail.com');
        $this->at('2027-02-10 10:00');
        $this->assertSame(0, $this->run_()); // the 10th is not the beginning of a month
    }

    public function test_nothing_goes_while_it_is_off_or_this_month_is(): void
    {
        $this->catchMails();
        $this->mailed();
        $this->at('2026-12-28 12:00');
        $this->assertSame(0, $this->run_());
        $this->on(['months' => ['2026-12' => ['off' => true]]]);
        $this->assertSame(0, $this->run_());
        $this->on(['mail' => ['reminder' => false]]);
        $this->assertSame(0, $this->run_());
        $this->assertSame(0, MonthlyMail::count());
    }

    public function test_a_failure_is_kept_with_its_reason_and_sent_again_only_when_asked(): void
    {
        $this->catchMails();
        $this->on();
        $c = $this->mailed();
        $this->at('2026-12-26 12:00');
        $was = config('mail.default');
        $this->breakMailer('550 5.1.1 no such user');
        $this->assertSame(0, $this->run_());
        $row = MonthlyMail::sole();
        $this->assertSame('failed', $row->status);
        $this->assertNotEmpty($row->error);
        $this->assertSame(1, MonthlyReach::counts('2026-12')['failed']);

        config(['mail.default' => $was]);
        $this->assertSame(0, $this->run_());
        $this->assertNull(app(MonthlyMailer::class)->again($row));
        $this->assertSame('sent', $row->fresh()->status);
        $this->assertStringContainsString('اتبعت', app(MonthlyMailer::class)->again($row->fresh()));
        $this->assertSame([$c->email], $this->sentTo());
    }

    public function test_a_mail_server_that_is_down_fails_one_and_leaves_the_rest_for_later(): void
    {
        $this->catchMails();
        $this->on();
        foreach (range(1, 4) as $i) {
            $this->mailed("a{$i}@gmail.com");
        }
        $this->at('2026-12-26 12:00');
        $was = config('mail.default');
        $this->breakMailer('Connection could not be established with host');
        $this->run_();
        $this->assertSame(1, MonthlyMail::count());
        config(['mail.default' => $was]);
        $this->assertSame(0, $this->run_());
        $this->at('2026-12-26 12:16');
        Cache::flush(); // the array cache keeps the real clock
        $this->assertSame(3, $this->run_());
    }

    public function test_a_small_batch_each_time_and_a_row_already_taken_is_left_alone(): void
    {
        $this->catchMails();
        $this->on();
        $first = $this->mailed('first@gmail.com');
        foreach (range(1, 12) as $i) {
            $this->mailed("a{$i}@gmail.com");
        }
        $this->at('2026-12-26 12:00');
        MonthlyMail::create(['customer_id' => $first->id, 'month' => '2026-12', 'kind' => 'reminder', 'status' => 'sending', 'email' => 'first@gmail.com', 'tried_at' => now()]);
        $this->assertSame([10, 2, 0], [$this->run_(), $this->run_(), $this->run_()]);
        $this->assertNotContains('first@gmail.com', $this->sentTo());
        $this->assertSame(['sent' => 12, 'waiting' => 1], array_filter(MonthlyReach::counts('2026-12')));
        $this->at('2026-12-26 12:20'); // cut in the middle: nobody knows, so he is asked
        $this->assertSame(1, MonthlyReach::counts('2026-12')['failed']);
    }

    public function test_they_go_out_behind_a_visit_and_by_the_command(): void
    {
        $this->catchMails();
        $this->on();
        $this->mailed();
        $this->at('2026-12-26 12:00');
        $this->getJson('/api/catalog')->assertOk();
        $this->assertSame(['salma@gmail.com'], $this->sentTo());
        $this->mailed('second@gmail.com');
        $this->getJson('/api/catalog')->assertOk(); // the turn is taken once in five minutes
        $this->assertCount(1, $this->sentTo());
        $this->artisan('florea:monthly-mails')->expectsOutput('1 sent.')->assertSuccessful();
        $this->artisan('florea:monthly-mails')->expectsOutput('0 sent.')->assertSuccessful();
        $this->on(['enabled' => false]);
        $this->artisan('florea:monthly-mails')->expectsOutputToContain('Nothing sent')->assertSuccessful();
    }

    public function test_the_link_asks_first_the_button_stops_them_and_the_discount_stays(): void
    {
        $this->catchMails();
        $this->on();
        $c = $this->mailed();
        $this->at('2026-12-26 12:00');
        $this->run_();
        $mail = Mail::mailer()->getSymfonyTransport()->messages()[0]->getOriginalMessage();
        $link = trim($mail->getHeaders()->get('List-Unsubscribe')->getBodyAsString(), '<> ');
        $this->assertSame('List-Unsubscribe=One-Click', $mail->getHeaders()->get('List-Unsubscribe-Post')->getBodyAsString());
        $this->assertStringContainsString('DECEMBER', $mail->getHtmlBody());
        $this->assertStringContainsString(e($link), $mail->getHtmlBody());
        $path = substr($link, strlen(rtrim((string) config('app.url'), '/')));

        $this->get($path)->assertOk()->assertSee('وقّف التذكير')->assertHeader('X-Robots-Tag');
        $this->assertNull($c->fresh()->reminder_off_at);
        $this->get(str_replace('to=', 'to=0', $path))->assertNotFound();
        $this->post('/reminder/'.$c->id)->assertNotFound();
        $this->post($path)->assertOk()->assertSee('التذكير واقف');
        $this->assertNotNull($c->fresh()->reminder_off_at);

        $this->getJson('/api/account/monthly', $h = $this->auth($c))->assertJsonPath('monthly.reminder', false)->assertJsonPath('monthly.used', false);
        $this->order($c->fresh())->assertCreated()->assertJsonPath('monthly_discount', 20);
        $this->putJson('/api/account/reminder', ['reminder' => true], $h)->assertJsonPath('monthly.reminder', true);
        $this->assertNull($c->fresh()->reminder_off_at);

        $c->fresh()->update(['email' => 'other@gmail.com']); // an old email does not stop the new address
        $this->post($path)->assertOk();
        $this->assertNull($c->fresh()->reminder_off_at);
    }

    public function test_the_address_in_the_account_is_checked_optional_and_only_asked_for_while_it_is_on(): void
    {
        $new = fn (string $phone, string $email) => $this->postJson('/api/account/register', ['name' => 'منى حسن', 'phone' => $phone, 'password' => 'ward-1234', 'email' => $email]);
        $new('01055550001', 'mona@gmail.com')->assertCreated();
        $this->assertNull(Customer::sole()->email);

        $this->on();
        $new('01055550002', 'not an email')->assertStatus(422)->assertJsonPath('fields', ['email']);
        $new('01055550002', 'mona@gmail.com')->assertCreated()->assertJsonPath('monthly.email', 'mona@gmail.com');
        $new('01055550003', '')->assertCreated()->assertJsonPath('monthly.email', null);

        $h = $this->auth(Customer::where('phone', '01055550002')->sole());
        $this->putJson('/api/account/reminder', ['email' => 'x@'], $h)->assertStatus(422)->assertJsonPath('error', 'invalid');
        $this->putJson('/api/account/reminder', ['email' => ''], $h)->assertOk()->assertJsonPath('monthly.email', null);
    }

    public function test_a_name_that_is_not_a_name_stays_out_of_the_mail(): void
    {
        $term = MonthlyCode::term(MonthlyCode::normalize(Setting::current()->monthly));
        $html = (new MonthlyCodeMail('reminder', 'http://bad.example/<b>x</b>', $term, 'https://florea.test/stop'))->render();
        $this->assertStringNotContainsString('bad.example', $html);
    }

    public function test_nothing_is_taken_while_the_mail_server_is_not_set_up(): void
    {
        $this->on();
        $this->mailed();
        $this->at('2026-12-26 12:00');
        $this->assertSame(0, $this->run_());
        $this->assertSame(0, MonthlyMail::count());
        $this->catchMails();
        $this->assertSame(1, $this->run_());
    }

    public function test_an_order_s_emails_name_the_discount(): void
    {
        $this->catchMails();
        $this->on();
        $this->order($this->customer(), over: ['customer' => ['name' => 'سلمى علي', 'phone' => '01012345678', 'governorate' => 'القاهرة', 'email' => 'order@gmail.com']])->assertCreated();
        $mail = collect(Mail::mailer()->getSymfonyTransport()->messages())->map(fn ($m) => $m->getOriginalMessage())->first(fn ($m) => $m->getTo()[0]->getAddress() === 'order@gmail.com');
        $this->assertStringContainsString('خصم شهر ديسمبر (DECEMBER)', $mail->getHtmlBody());
        $this->assertStringContainsString('570', $mail->getHtmlBody());
    }
}
