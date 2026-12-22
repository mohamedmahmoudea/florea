<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    public $timestamps = false;
    protected $guarded = [];
    protected $hidden = ['unit_cost'];

    protected function casts(): array
    {
        return ['spec' => 'array', 'unit_price' => 'int', 'unit_cost' => 'int', 'qty' => 'int'];
    }

    /** Placed before its product had a cost: «الأرباح» can copy today's onto it. */
    public function scopeCostable(Builder $query): void
    {
        $query->whereNull('unit_cost')->whereIn('product_id', Product::withTrashed()->whereNotNull('cost')->select('id'));
    }

    /** The colours as the dashboard and the invoice show them: the typed text, else the builder's picks. */
    public function colorsLine(): string
    {
        return (string) ($this->colors ?: implode('، ', (array) ($this->spec['colors'] ?? [])));
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
