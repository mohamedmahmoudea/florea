<?php

namespace App\Models;

use App\Support\Dimensions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One size of a product (docs/SIZES.md). Like the product, `price` is what the owner typed; a customer pays salePrice(). A discount,
 * a cost or preparation days left empty are the product's own. An order copies all of it, so deleting a size changes no order.
 */
class ProductSize extends Model
{
    use SoftDeletes;

    /** A stock at this or below it is said in «محتاج منك». */
    public const LOW_STOCK = 2;

    public const MAX = 20;

    protected $guarded = [];

    protected $hidden = ['cost', 'sku'];

    protected $attributes = ['unit' => 'cm', 'available' => true, 'is_default' => false, 'sort' => 0];

    protected function casts(): array
    {
        return ['price' => 'int', 'old_price' => 'int', 'discount_percent' => 'int', 'cost' => 'int', 'stock' => 'int', 'images' => 'array',
            'available' => 'bool', 'is_default' => 'bool', 'lead_days' => 'int', 'sort' => 'int'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function percent(): int
    {
        return (int) ($this->discount_percent ?? $this->product?->discount_percent);
    }

    public function salePrice(): int
    {
        return Product::less((int) $this->price, $this->percent());
    }

    public function struckPrice(): ?int
    {
        return Product::struck((int) $this->price, $this->old_price, $this->percent());
    }

    public function unitCost(): ?int
    {
        return $this->cost ?? $this->product?->cost;
    }

    public function leadDays(): int
    {
        return (int) ($this->lead_days ?? $this->product?->lead_days);
    }

    /** Can be ordered now: not stopped, and either made to order or at least one is ready. */
    public function ok(): bool
    {
        return $this->available && ($this->stock === null || $this->stock > 0);
    }

    /** @return array<string, mixed>|null App\Support\Dimensions */
    public function dims(): ?array
    {
        return Dimensions::fromFields($this->attributes);
    }

    /** What an order line keeps of it. @return array<string, mixed> */
    public function snapshot(): array
    {
        return [
            'ar' => $this->name_ar, 'en' => $this->name_en ?: $this->name_ar,
            'dimsAr' => Dimensions::text($this->dims()), 'dimsEn' => Dimensions::text($this->dims(), 'en'),
            'lead' => $this->leadDays(),
        ] + ($this->sku ? ['sku' => $this->sku] : []);
    }

    /** The stock was moved by a guarded query, which fires nothing: the store's pages and «محتاج منك» are told here. */
    public function moved(): void
    {
        $this->fireModelEvent('saved', false);
    }
}
