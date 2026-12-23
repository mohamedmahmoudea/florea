<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/** One send, as «الميلات» lists it: the address is masked before it gets here (App\Support\Email::mask). */
class MailLog extends Model
{
    use MassPrunable;

    public const KEEP_DAYS = 90;

    public const UPDATED_AT = null;

    protected $guarded = [];

    /** status => [badge tone, word] */
    public const STATES = ['sent' => ['success', 'اتبعت'], 'failed' => ['error', 'فشل'], 'logged' => ['cream', 'ماوصلش']];

    protected function casts(): array
    {
        return ['test' => 'bool', 'created_at' => 'datetime'];
    }

    /** Failed in the last 7 days and never got through since (a test send does not count): what «محتاج منك» counts and «الميلات» lists. */
    public function scopeStuck(Builder $query): void
    {
        $query->where('mail_logs.status', 'failed')->where('mail_logs.test', false)->where('mail_logs.created_at', '>=', now()->subDays(7))
            ->whereNotExists(fn ($later) => $later->from('mail_logs as later')
                // «حد ما كمّلش» is about no order: a later one that got through settles it
                ->where(fn ($same) => $same->whereColumn('later.order_id', 'mail_logs.order_id')
                    ->orWhere(fn ($none) => $none->whereNull('later.order_id')->whereNull('mail_logs.order_id')->where('later.test', false)))
                ->whereColumn('later.key', 'mail_logs.key')->whereColumn('later.id', '>', 'mail_logs.id')->where('later.status', 'sent'));
    }

    /** The host runs no scheduler: OrderMailer prunes as it sends. */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
