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
        return ['spec' => 'array', 'unit_price' => 'int', 'unit_cost' => 'int', 'qty' => 'int', 'size' => 'array', 'size_id' => 'int', 'stock_taken' => 'int'];
    }

    /** Placed before its product, or its size, had a cost: «الأرباح» can copy today's onto it (currentCost). Never a special size. */
    public function scopeCostable(Builder $query): void
    {
        $query->whereNull('unit_cost')->where(fn (Builder $q) => $q
            ->whereIn('size_id', ProductSize::withTrashed()->whereNotNull('cost')->select('id'))
            ->orWhere(fn (Builder $q) => $q->whereIn('product_id', Product::withTrashed()->whereNotNull('cost')->select('id'))
                ->where(fn (Builder $q) => $q->whereNull('size')->orWhereNotNull('size_id'))));
    }

    /** The colours as the dashboard and the invoice show them: the typed text, else the builder's picks. */
    public function colorsLine(): string
    {
        return (string) ($this->colors ?: implode('، ', (array) ($this->spec['colors'] ?? [])));
    }

    /** «صغير (25–30 × 15 سم)», «مقاس خاص (120 × 150 سم)»; '' for a line without a size. */
    public function sizeLine(string $lang = 'ar'): string
    {
        if (! $this->size) {
            return '';
        }
        $dims = (string) ($this->size[$lang === 'ar' ? 'dimsAr' : 'dimsEn'] ?? '');

        return $this->size[$lang].($dims !== '' ? ' ('.$dims.')' : '');
    }

    /** What the customer wrote with a special size. */
    public function sizeNotes(): string
    {
        return (string) ($this->size['notes'] ?? '');
    }

    /** The piece and its size on one line, where there is no room for two. */
    public function fullName(): string
    {
        return $this->name_snapshot.(($size = $this->sizeLine()) !== '' ? ' - '.$size : '');
    }

    /** The size as the store's own pages show it, or null. @return array{ar: string, en: string, dimsAr: string, dimsEn: string}|null */
    public function sizeForStore(): ?array
    {
        return $this->size ? array_merge(['ar' => '', 'en' => '', 'dimsAr' => '', 'dimsEn' => ''], array_intersect_key($this->size, ['ar' => 1, 'en' => 1, 'dimsAr' => 1, 'dimsEn' => 1])) : null;
    }

    /** What a sized line should have cost: its size's own cost, else the product's. Never for a special size, which costs what it costs. */
    public function currentCost(): ?int
    {
        if ($this->size_id !== null) {
            return ProductSize::withTrashed()->find($this->size_id)?->unitCost();
        }

        return $this->size ? null : $this->product()->withTrashed()->first()?->cost;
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
