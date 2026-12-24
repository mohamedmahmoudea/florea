<?php

namespace App\Services\Monthly;

use App\Models\MonthlyMail;
use App\Support\MonthlyCode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * «التذكير وصل لمين»: every account of a month in exactly one state. What was really sent comes first, then whoever does not need it,
 * then why it could not go. «اتبعتت» is what the mail server took from us; whether it was read, or even reached, nobody here knows.
 */
final class MonthlyReach
{
    /** state => [the word, badge tone] */
    public const STATES = [
        'sent' => ['اتبعتت', 'success'],
        'failed' => ['فشلت', 'error'],
        'no_email' => ['مفيش إيميل', 'cream'],
        'off' => ['قفل التذكير', 'muted'],
        'waiting' => ['لسه ما جاش ميعاده', 'lilac'],
        'missed' => ['ما اتبعتلوش', 'cream'],
        'used' => ['استخدم الكود فمش محتاج', 'olive'],
    ];

    /** The accounts of a month: id, name, phone, state, and of the email its id, address, reason and times. */
    public static function query(string $month, string $kind = 'reminder', ?string $state = null): Builder
    {
        $accounts = DB::table('customers')
            ->leftJoin('monthly_mails as m', fn ($j) => $j->on('m.customer_id', '=', 'customers.id')->where('m.month', $month)->where('m.kind', $kind))
            ->leftJoin('monthly_redemptions as r', fn ($j) => $j->on('r.customer_id', '=', 'customers.id')->where('r.month', $month))
            ->where('customers.created_at', '<', self::end($month))
            ->select('customers.id', 'customers.name', 'customers.phone', 'customers.email', 'm.id as mail_id', 'm.email as sent_to', 'm.error', 'm.sent_at', 'm.tried_at')
            ->selectRaw("CASE WHEN m.status = 'sent' THEN 'sent' WHEN r.id IS NOT NULL THEN 'used'
                WHEN m.status = 'failed' OR (m.status = 'sending' AND m.tried_at < ?) THEN 'failed'
                WHEN m.id IS NOT NULL THEN 'waiting' WHEN customers.email IS NULL THEN 'no_email' WHEN customers.reminder_off_at IS NOT NULL THEN 'off'
                ELSE '".($month < MonthlyCode::month() ? 'missed' : 'waiting')."' END as state", [now()->subMinutes(MonthlyMail::STUCK_MINUTES)->toDateTimeString()]);

        return DB::query()->fromSub($accounts, 'a')->when($state, fn (Builder $q) => $q->where('state', $state));
    }

    /** @return array<string, int> each state, whether anyone is in it or not */
    public static function counts(string $month, string $kind = 'reminder'): array
    {
        $by = self::query($month, $kind)->selectRaw('state, COUNT(*) as n')->groupBy('state')->pluck('n', 'state');

        return array_map(fn (string $s) => (int) ($by[$s] ?? 0), array_combine(array_keys(self::STATES), array_keys(self::STATES)));
    }

    /** The months something happened in, newest first, and with $now this one whatever happened in it. @return list<string> */
    public static function months(bool $now = true): array
    {
        return collect($now ? [MonthlyCode::month()] : [])
            ->merge(DB::table('monthly_mails')->distinct()->pluck('month'))
            ->merge(DB::table('orders')->whereNotNull('monthly_month')->distinct()->pluck('monthly_month'))
            ->unique()->sortDesc()->values()->all();
    }

    /** What the table says of a failure. */
    public static function reason(object $row): string
    {
        return $row->error ?: MonthlyMail::CUT;
    }

    /** The accounts that could use a month's code: all that were opened before it ended. */
    public static function entitled(string $month): int
    {
        return DB::table('customers')->where('created_at', '<', self::end($month))->count();
    }

    private static function end(string $month): string
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $month.'-01', MonthlyCode::TZ)->addMonth()->toDateTimeString();
    }
}
