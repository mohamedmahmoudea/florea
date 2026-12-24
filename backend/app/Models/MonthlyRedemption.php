<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The month's code used by an account. (customer_id, month) is unique: once each month. Taking the row away gives the code back. */
class MonthlyRedemption extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
