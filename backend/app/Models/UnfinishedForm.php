<?php

namespace App\Models;

use App\Support\Notices;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One shopper who typed a number or an email and never sent the form. Written and cleared by App\Support\Unfinished. */
class UnfinishedForm extends Model
{
    /** They may still be typing: the shop sees them after this long without a letter. */
    public const QUIET_MINUTES = 30;

    /** Nobody reached them by then: their details are deleted on their own. */
    public const KEEP_DAYS = 30;

    /** Where they stopped. */
    public const STAGES = ['checkout' => 'إتمام الطلب', 'register' => 'حساب جديد'];

    protected $guarded = [];

    protected static function booted(): void
    {
        static::deleted(fn (UnfinishedForm $f) => Notices::forget('unfinished', (string) $f->id));
    }

    protected function casts(): array
    {
        return ['items' => 'array', 'typed_at' => 'datetime', 'contacted_at' => 'datetime', 'notified_at' => 'datetime'];
    }

    public function scopeVisible(Builder $q): void
    {
        $q->whereBetween('typed_at', [now()->subDays(self::KEEP_DAYS), now()->subMinutes(self::QUIET_MINUTES)]);
    }

    public function scopeWaiting(Builder $q): void
    {
        $q->whereNull('contacted_at');
    }

    /** What to call them when the name was left empty. */
    public function who(): string
    {
        return $this->name ?: ($this->phone ?: (string) $this->email);
    }

    public function stageLabel(): string
    {
        return self::STAGES[$this->stage] ?? $this->stage;
    }

    public function pieces(): int
    {
        return (int) collect($this->items ?? [])->sum('qty');
    }
}
