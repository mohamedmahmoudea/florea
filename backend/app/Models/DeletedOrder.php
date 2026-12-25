<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What is left of an order deleted for good: who deleted it, when, why, and how much had come in. No sale, profit or report reads it. */
class DeletedOrder extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['status' => OrderStatus::class, 'items' => 'array', 'total' => 'int', 'paid' => 'int', 'ordered_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
