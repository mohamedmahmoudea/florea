<?php

namespace App\Models;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Support\MonthlyCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'source' => OrderSource::class,
            'rush' => 'bool',
            'price_pending' => 'bool',
            'wanted_date' => 'date',
            'due_date' => 'date',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class);
    }

    /** The code of a sister shop used on this order (docs/FAMILY.md), if any. */
    public function familyRedemption(): HasOne
    {
        return $this->hasOne(FamilyRedemption::class);
    }

    /** Adds items_total and paid as subqueries (money is never stored). */
    public function scopeWithMoney(Builder $query): void
    {
        $query->addSelect([
            'orders.*',
            'items_total' => OrderItem::query()
                ->selectRaw('COALESCE(SUM(unit_price * qty), 0)')
                ->whereColumn('order_items.order_id', 'orders.id')
                ->whereNotNull('unit_price'),
            'paid' => Payment::query()
                ->selectRaw("COALESCE(SUM(CASE WHEN kind = 'refund' THEN -amount ELSE amount END), 0)")
                ->whereColumn('payments.order_id', 'orders.id'),
        ]);
    }

    public function total(): int
    {
        return (int) ($this->items_total ?? 0) + (int) $this->shipping_fee - $this->offCode() - (int) $this->discount;
    }

    /** What a code took off: a sister shop's (docs/FAMILY.md) or the month's (docs/MONTHLY-CODE.md). An order has one of them at most. */
    public function offCode(): int
    {
        return (int) $this->family_discount + (int) $this->monthly_discount;
    }

    /** «خصم شهر ديسمبر (DECEMBER)»: why the month's discount is there, wherever the order shows its money. */
    public function monthlyLabel(): string
    {
        return 'خصم شهر '.MonthlyCode::name((string) $this->monthly_month).' ('.$this->monthly_code.')';
    }

    /** The same rule as OrderFilters::sales(), for an order already in hand. */
    public function isSale(): bool
    {
        return $this->status !== OrderStatus::Cancelled && ! $this->price_pending;
    }

    public function balance(): int
    {
        return $this->total() - (int) ($this->paid ?? 0);
    }

    /** Amount paid beyond the total (refunds counted negative); 0 unless overpaid. */
    public function overpaid(): int
    {
        return max(0, -$this->balance());
    }
}
