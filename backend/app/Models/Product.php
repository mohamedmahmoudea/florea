<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * `price` is what the owner typed and no discount ever changes it. What a customer sees and pays is salePrice(), with
 * struckPrice() crossed out beside it: the catalog, the order, the popup and the dashboard all ask these two, never the columns.
 *
 * A product offered in sizes (docs/SIZES.md) answers with those of its cheapest size that can be ordered: «يبدأ من». The typed price
 * stays as it was, for the day the sizes are switched off.
 */
class Product extends Model
{
    public const MAX_DISCOUNT = 90;

    public const MAX_COST = 100000;

    use HasFactory, SoftDeletes;

    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];

    /** What the shop pays is the owner's own business: it never leaves through a model turned into JSON (the catalog names its fields one by one). */
    protected $hidden = ['cost'];

    protected function casts(): array
    {
        return ['images' => 'array', 'best' => 'bool', 'is_new' => 'bool', 'visible' => 'bool', 'discount_percent' => 'int', 'cost' => 'int',
            'sizes_on' => 'bool', 'dims' => 'array', 'handmade_note' => 'bool', 'custom_size' => 'array'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** Every size that was not deleted, in the owner's order. Load it with a list of products: the prices ask for it. */
    public function sizes(): HasMany
    {
        // chaperone: each size knows its product without asking again
        return $this->hasMany(ProductSize::class)->orderBy('sort')->orderBy('id')->chaperone('product');
    }

    /** Sold by size: switched on, and there is a size. A switch with nothing under it changes nothing. */
    public function sized(): bool
    {
        return $this->sizes_on && $this->sizes->isNotEmpty();
    }

    /** The size a card speaks for: the cheapest that can be ordered, or the cheapest of all when none can. Null for a product without sizes. */
    public function fromSize(): ?ProductSize
    {
        if (! $this->sized()) {
            return null;
        }
        $ok = $this->sizes->filter(fn (ProductSize $s) => $s->ok());

        return ($ok->isEmpty() ? $this->sizes : $ok)->sortBy(fn (ProductSize $s) => $s->salePrice())->first();
    }

    /** What one piece costs now. */
    public function salePrice(): int
    {
        return $this->fromSize()?->salePrice() ?? self::less((int) $this->price, (int) $this->discount_percent);
    }

    /** The price crossed out beside it, or null: the old price the owner typed, or the full price while there is a percent off. */
    public function struckPrice(): ?int
    {
        return ($size = $this->fromSize()) ? $size->struckPrice() : self::struck((int) $this->price, $this->old_price, (int) $this->discount_percent);
    }

    /** A percent off. The discount is rounded up to a whole pound, in the customer's favour; same sum as sale() in public/admin/prices.js. */
    public static function less(int $price, int $percent): int
    {
        return $percent > 0 ? max(1, $price - intdiv($price * $percent + 99, 100)) : $price;
    }

    public static function struck(int $price, ?int $old, int $percent): ?int
    {
        $old = $percent > 0 ? max((int) $old, $price) : (int) $old;

        return $old > self::less($price, $percent) ? $old : null;
    }

    /** What is left of the price a customer pays after the cost, in percent; null while there is no cost. Same sum as public/admin/costs.js. */
    public function margin(): ?float
    {
        $price = $this->salePrice();
        $cost = ($size = $this->fromSize()) ? $size->unitCost() : $this->cost;

        return self::marginOf($price, $cost);
    }

    public static function marginOf(int $price, ?int $cost): ?float
    {
        return $cost === null || $price < 1 ? null : round(($price - $cost) / $price * 100, 1);
    }

    /** @return array<int, string> */
    public function imageUrls(): array
    {
        $base = rtrim((string) config('florea.store_url'), '/');

        return array_map(
            fn ($path) => preg_match('#^https?://#i', $path) ? $path : $base.'/'.ltrim($path, '/'),
            array_values($this->images ?? [])
        );
    }
}
