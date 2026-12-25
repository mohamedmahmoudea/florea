<?php

namespace App\Support;

use App\Enums\OrderStatus;
use App\Mail\ShopMails;
use App\Models\MailLog;
use App\Models\Order;
use App\Models\StaffNotice;
use Illuminate\Support\Facades\DB;

/**
 * The bell: what happened since the owner last looked. «محتاج منك» on «النهارده» is what is still to do; this is the news.
 * Its count travels with the dashboard's one poll (App\Http\Controllers\Admin\BadgeController). The dashboard has one
 * account, so what was read is `read_at` on the notice itself.
 */
final class Notices
{
    /** type => title */
    public const TYPES = [
        'unfinished' => 'حد ما كمّلش',
        'new_order' => 'طلب جديد',
        'cancelled' => 'طلب اتلغى',
        'returned' => 'طلب رجع',
        'mail_failed' => 'ميل ما اتبعتش',
    ];

    private const SHOWN = 30;

    private const KEEP_DAYS = 30;

    public static function register(): void
    {
        // an order typed in the dashboard is no news to the one who typed it
        Order::created(function (Order $o) {
            if ($o->source?->fromStore()) {
                self::order('new_order', $o);
            }
        });
        Order::updated(function (Order $o) {
            if ($o->wasChanged('status') && in_array($o->status, [OrderStatus::Cancelled, OrderStatus::Returned], true)) {
                self::order($o->status->value, $o, auth('web')->check());
            }
        });
        Order::deleted(fn (Order $o) => DB::afterCommit(fn () => rescue(fn () => StaffNotice::query()->where('subject', 'order:'.$o->id)->delete())));
        MailLog::created(function (MailLog $l) {
            // «ابعت تجربة» says why on the spot
            if ($l->status === 'failed' && ! $l->test) {
                // a mail server that is down fails every mail: one line a day says it
                self::add('mail_failed', now()->toDateString(), '«'.(ShopMails::MAILS[$l->key]['label'] ?? $l->key).'»: '.$l->error, '/admin/mails?log=failed#h-log');
            }
        });
    }

    /** Once it is really saved, with its lines and its code. $own: the owner did it here, so it is listed and already read. */
    private static function order(string $type, Order $order, bool $own = false): void
    {
        DB::afterCommit(fn () => rescue(function () use ($type, $order, $own) {
            $o = Order::query()->withMoney()->find($order->id);
            if ($o !== null) {
                $total = $o->price_pending ? 'السعر لسه هيتحدد' : Fmt::money($o->total());
                self::add($type, 'order:'.$o->id, implode(' · ', array_filter([$o->code, $o->customer_name, $total])), '/admin/orders/'.$o->id, $own);
            }
        }));
    }

    /** The same thing happening again is news again, at the top and unread. A failure here never stops what caused it. */
    public static function add(string $type, string $subject, string $text, string $path, bool $read = false): void
    {
        rescue(fn () => DB::transaction(function () use ($type, $subject, $text, $path, $read) {
            self::forget($type, $subject);
            StaffNotice::query()->insertOrIgnore(['type' => $type, 'subject' => $subject, 'text' => mb_substr($text, 0, 200), 'path' => $path, 'created_at' => now(), 'read_at' => $read ? now() : null]);
        }, 3)); // two at once can deadlock on the empty places between rows
    }

    public static function forget(string $type, string $subject): void
    {
        StaffNotice::query()->where('type', $type)->where('subject', $subject)->delete();
    }

    public static function prune(): void
    {
        StaffNotice::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
    }

    /** How many are new. */
    public static function count(): int
    {
        return StaffNotice::query()->whereNull('read_at')->count();
    }

    /** @return list<array{id: int, type: string, title: string, text: string, ago: string, at: string, read: bool}> the last ones, new or not */
    public static function latest(): array
    {
        return StaffNotice::query()->latest('id')->limit(self::SHOWN)->get()->map(fn (StaffNotice $n) => [
            'id' => $n->id,
            'type' => $n->type,
            'title' => self::TYPES[$n->type] ?? $n->type,
            'text' => $n->text,
            'ago' => Fmt::ago($n->created_at),
            'at' => $n->created_at->toIso8601String(),
            'read' => $n->read_at !== null,
        ])->all();
    }

    /** One of them, or all when none is named. */
    public static function read(?StaffNotice $one = null): void
    {
        StaffNotice::query()->whereNull('read_at')->when($one, fn ($q) => $q->whereKey($one->id))->update(['read_at' => now()]);
    }
}
