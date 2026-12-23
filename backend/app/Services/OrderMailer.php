<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Mail\OrderMail;
use App\Mail\ShopMails;
use App\Mail\UnfinishedMail;
use App\Models\MailLog;
use App\Models\Order;
use App\Models\UnfinishedForm;
use App\Support\Email;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends the order emails behind the response (the server has no queue worker), so nobody waits for the mail server, and a failure
 * there never reaches the order: it is a line in `mail_logs`. `order_mails` holds one row per order and email, so a status that goes
 * back and forth, or a double click, sends each email once.
 */
class OrderMailer
{
    public function placed(Order $order): void
    {
        $this->later($order->id, 'order_received');
        // an order typed in the dashboard is no news to the one who typed it
        if ($order->source->fromStore()) {
            $this->later($order->id, 'admin_new_order');
        }
    }

    public function statusChanged(Order $order, OrderStatus $to): void
    {
        if ($key = ShopMails::forStatus($to)) {
            $this->later($order->id, $key);
        }
        if ($to === OrderStatus::Cancelled) {
            $this->later($order->id, 'admin_cancelled');
        }
    }

    /**
     * To the owner: who typed their details and stopped, all of them in one email. Called behind a response already
     * (App\Support\Unfinished::sweep).
     *
     * @param  Collection<int, UnfinishedForm>  $forms
     */
    public function unfinished(Collection $forms): void
    {
        if (ShopMails::isOn('admin_unfinished') && ($to = ShopMails::alertsTo())) {
            $this->send(new UnfinishedMail($forms), 'admin_unfinished', $to, null);
        }
    }

    /** After the change is really saved (an outer transaction may still roll it back), then after the response. */
    private function later(int $orderId, string $key): void
    {
        DB::afterCommit(fn () => defer(fn () => rescue(fn () => $this->deliver($orderId, $key)))->always());
    }

    public function deliver(int $orderId, string $key): void
    {
        ignore_user_abort(true);
        $order = Order::query()->withMoney()->with('items')->find($orderId);
        $to = ShopMails::forAdmin($key) ? ShopMails::alertsTo() : $order?->email;
        if ($order === null || ! $to) {
            return;
        }
        // Taken even when the email is switched off: what happened while it was off is not sent when it comes back on.
        $first = DB::table('order_mails')->insertOrIgnore(['order_id' => $order->id, 'key' => $key, 'created_at' => now()]) === 1;
        if (! $first || ! ShopMails::isOn($key)) {
            return;
        }
        if ($this->send(new OrderMail($key, $order), $key, $to, $order->id) !== null) {
            // it never left, so the next time the order gets here it may try again
            DB::table('order_mails')->where(['order_id' => $order->id, 'key' => $key])->delete();
        }
    }

    /** «ابعت تجربة»: the sample order, now, whatever the switch says. @return ?string why it failed */
    public function test(string $key, string $to): ?string
    {
        return $this->send(ShopMails::sample($key), $key, $to, null, true);
    }

    /** @return ?string the short reason of a failure */
    private function send(Mailable $mail, string $key, string $to, ?int $orderId, bool $test = false): ?string
    {
        $error = null;
        try {
            Mail::to($to)->send($mail);
        } catch (Throwable $e) {
            $error = self::reason($e);
        }
        rescue(function () use ($key, $to, $orderId, $test, $error) {
            MailLog::create([
                'key' => $key, 'order_id' => $orderId, 'recipient' => Email::mask($to), 'test' => $test, 'error' => $error,
                'status' => $error !== null ? 'failed' : (ShopMails::isReal() ? 'sent' : 'logged'),
            ]);
            (new MailLog)->pruneAll();
        });

        return $error;
    }

    /** In the owner's words. The raw message stays out: it can hold the account's name or the customer's address. */
    private static function reason(Throwable $e): string
    {
        $m = $e->getMessage();
        $code = preg_match('/got code "?(\d{3})\b/', $m, $x) ? $x[1] : '';

        return match (true) {
            str_contains(strtolower($m), 'authenticat') => 'سيرفر الميل رفض اسم المستخدم أو كلمة السر',
            preg_match('/connection|timed out|getaddrinfo|stream_socket/i', $m) === 1 => 'ماقدرناش نوصل لسيرفر الميل',
            in_array($code, ['550', '551', '553', '554'], true) => 'السيرفر رفض العنوان ده',
            $code === '552' => 'صندوق الميل اللي رايح له مليان',
            default => 'الإرسال وقف في النص',
        }.($code !== '' ? " ({$code})" : ' ('.class_basename($e).')');
    }
}
