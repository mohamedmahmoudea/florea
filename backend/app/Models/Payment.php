<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    public const KINDS = ['deposit' => 'عربون', 'balance' => 'باقي المبلغ', 'refund' => 'استرجاع'];

    public $timestamps = false;
    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'int', 'paid_at' => 'date', 'by_collect' => 'bool'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
