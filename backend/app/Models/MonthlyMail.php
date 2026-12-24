<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One email about the month's code to one account (App\Services\Monthly\MonthlyMailer). (customer_id, month, kind) is unique. */
class MonthlyMail extends Model
{
    public const UPDATED_AT = null;

    public const KINDS = ['reminder' => 'التذكير', 'start' => 'أول الشهر', 'last' => 'آخر يوم'];

    /** Still «sending» after this long: the server stopped half-way, and nobody knows whether it left. */
    public const STUCK_MINUTES = 10;

    public const CUT = 'الإرسال اتقطع في النص';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['tried_at' => 'datetime', 'sent_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** What «ابعت تاني» may send: it failed, or its sending stopped half-way. */
    public function scopeFailed(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->where('status', 'failed')
            ->orWhere(fn (Builder $w) => $w->where('status', 'sending')->where('tried_at', '<', now()->subMinutes(self::STUCK_MINUTES))));
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
