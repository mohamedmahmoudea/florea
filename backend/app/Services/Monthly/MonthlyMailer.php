<?php

namespace App\Services\Monthly;

use App\Mail\ShopMails;
use App\Models\Customer;
use App\Models\MonthlyMail;
use App\Models\MonthlyRedemption;
use App\Models\Setting;
use App\Services\OrderMailer;
use App\Support\MonthlyCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;

/**
 * The emails about the month's code: «التذكير» near its end, and if they are switched on «أول الشهر» and «آخر يوم». The host has no
 * scheduler, so a few go out behind a visit (App\Http\Middleware\SweepUnfinished); `php artisan florea:monthly-mails` does the same work.
 * Each account gets each kind once a month: its row is taken in the database before anything is sent.
 */
final class MonthlyMailer
{
    public const BATCH = 10;

    /** The last hour anything is sent before. */
    private const UNTIL = 21;

    /** «أول الشهر» goes out in these first days, so an account opened on the 20th is not told that the month has begun. */
    private const START_DAYS = 3;

    /** A slow mail server is left for the next visit. */
    private const SECONDS = 20;

    private const PAUSE = 'monthly.mails.paused';

    private const PAUSE_SECONDS = 900;

    public function __construct(private OrderMailer $mailer) {}

    /** @return int how many left */
    public function run(int $limit = self::BATCH): int
    {
        $s = MonthlyCode::on();
        // nothing is taken while the mail server is not set up: they go out once it is
        if ($s === null || ($kind = self::due($s)) === null || ! ShopMails::isReady() || Cache::has(self::PAUSE)) {
            return 0;
        }
        $term = MonthlyCode::term($s);
        $started = microtime(true);
        $sent = 0;
        foreach (self::waiting($term['month'], $kind)->orderBy('id')->limit($limit)->pluck('id') as $id) {
            if (microtime(true) - $started > self::SECONDS) {
                break;
            }
            // asked again, one by one: the code can be used and the reminders stopped while the others were being sent
            $customer = self::waiting($term['month'], $kind)->find($id);
            if ($customer === null || MonthlyMail::query()->insertOrIgnore([
                'customer_id' => $id, 'month' => $term['month'], 'kind' => $kind, 'status' => 'sending', 'email' => $customer->email, 'tried_at' => now(), 'created_at' => now(),
            ]) !== 1) {
                continue; // another visit has it
            }
            $error = $this->send(MonthlyMail::query()->where(['customer_id' => $id, 'month' => $term['month'], 'kind' => $kind])->firstOrFail(), $customer, $term);
            $sent += $error === null ? 1 : 0;
            if (OrderMailer::serverDown($error)) {
                Cache::put(self::PAUSE, 1, self::PAUSE_SECONDS); // one failure says it; the rest wait instead of failing too
                break;
            }
        }

        return $sent;
    }

    /** «ابعت تاني»: a failed one again, now, to the address the account has today. @return ?string why not */
    public function again(MonthlyMail $mail): ?string
    {
        $s = MonthlyCode::on();
        $customer = $mail->customer;
        $why = match (true) {
            $s === null => 'كود الخصم الشهري مقفول دلوقتي.',
            $mail->month !== MonthlyCode::month() || ! MonthlyCode::term($s)['open'] => 'الكود بتاع الشهر ده مش شغال، فمفيش تذكير يتبعت.',
            $customer === null || ! $customer->email => 'العميل ده مفيش إيميل في حسابه.',
            $customer->reminder_off_at !== null => 'العميل قفل التذكير، فمش هنبعتله.',
            MonthlyRedemption::query()->where('customer_id', $customer->id)->where('month', $mail->month)->exists() => 'العميل استخدم الكود خلاص، فمش محتاج تذكير.',
            default => null,
        };
        if ($why !== null) {
            return $why;
        }
        // two presses at once: one of them sends
        $mine = MonthlyMail::query()->whereKey($mail->id)->failed()->update(['status' => 'sending', 'email' => $customer->email, 'error' => null, 'tried_at' => now()]) === 1;
        if (! $mine) {
            return 'الميل ده اتبعت أو بيتبعت دلوقتي.';
        }
        $error = $this->send($mail->refresh(), $customer, MonthlyCode::term($s));

        return $error === null ? null : 'ماتبعتش: '.$error;
    }

    private function send(MonthlyMail $mail, Customer $customer, array $term): ?string
    {
        ignore_user_abort(true);
        $error = $this->mailer->monthly($mail->kind, $customer, $term, self::stopLink($customer));
        $mail->update($error === null ? ['status' => 'sent', 'error' => null, 'sent_at' => now()] : ['status' => 'failed', 'error' => $error]);

        return $error;
    }

    /** What goes out at this moment, or null. One kind at a time: on the last day «آخر يوم» is instead of a reminder that never got its turn. */
    public static function due(array $s): ?string
    {
        $now = MonthlyCode::now();
        $term = MonthlyCode::term($s);
        $from = $s['mail']['hour'];
        if (! $term['open'] || $now->hour < $from || $now->hour >= max(self::UNTIL, $from + 1)) {
            return null;
        }

        return match (true) {
            $s['mail']['last'] && $term['days_left'] === 0 => 'last',
            $s['mail']['reminder'] && $term['days_left'] <= $s['mail']['days'] => 'reminder',
            $s['mail']['start'] && $now->day <= self::START_DAYS => 'start',
            default => null,
        };
    }

    /** The accounts this kind can still go to: an address they saved, reminders on, a day old, the code not used, not written to yet. @return Builder<Customer> */
    public static function waiting(string $month, string $kind): Builder
    {
        return Customer::query()->whereNotNull('email')->whereNull('reminder_off_at')->where('created_at', '<=', now()->subDay())
            ->whereNotExists(fn ($q) => $q->from('monthly_redemptions')->whereColumn('customer_id', 'customers.id')->where('month', $month))
            ->whereNotExists(fn ($q) => $q->from('monthly_mails')->whereColumn('customer_id', 'customers.id')->where('month', $month)->where('kind', $kind));
    }

    /** Signed for this account and this address. Built on APP_URL and never on the visit it is sent behind, whose Host header is the visitor's to write. */
    public static function stopLink(Customer $customer): string
    {
        return rtrim((string) config('app.url'), '/').URL::signedRoute('reminder.stop', ['customer' => $customer->id, 'to' => self::address((string) $customer->email)], absolute: false);
    }

    public static function address(string $email): string
    {
        return substr(hash('sha256', mb_strtolower($email)), 0, 16);
    }

    /** Whether any of these go out in this shop at all (the table's filter shows only the kinds that can have rows). @return list<string> */
    public static function kinds(?Setting $setting, string $month): array
    {
        $mail = MonthlyCode::normalize($setting?->monthly)['mail'];
        $used = MonthlyMail::query()->where('month', $month)->distinct()->pluck('kind')->all();

        return array_values(array_filter(array_keys(MonthlyMail::KINDS), fn (string $k) => $k === 'reminder' || $mail[$k] || in_array($k, $used, true)));
    }
}
