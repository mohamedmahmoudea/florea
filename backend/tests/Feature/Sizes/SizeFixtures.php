<?php

namespace Tests\Feature\Sizes;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductSize;
use App\Models\User;
use App\Services\OrderStatusChanger;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** One product of the repo's own catalog, «bouquet-tulip» at 590, offered in three sizes. */
trait SizeFixtures
{
    protected Product $product;

    protected ProductSize $small;

    protected ProductSize $medium;

    protected ProductSize $large;

    protected function sizedProduct(array $product = []): void
    {
        Artisan::call('florea:import-catalog');
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->product = Product::findOrFail('bouquet-tulip');
        $this->product->update(['sizes_on' => true, 'cost' => 100, 'lead_days' => 3] + $product);
        $this->small = $this->addSize(['name_ar' => 'صغير', 'name_en' => 'Small', 'price' => 150, 'length_from' => 25, 'length_to' => 30, 'width_from' => 15, 'cost' => 60, 'sort' => 0]);
        $this->medium = $this->addSize(['name_ar' => 'متوسط', 'name_en' => 'Medium', 'price' => 300, 'stock' => 3, 'lead_days' => 5, 'sort' => 1]);
        $this->large = $this->addSize(['name_ar' => 'كبير', 'price' => 450, 'stock' => 1, 'lead_days' => 9, 'sort' => 2]);
        $this->product->unsetRelation('sizes');
    }

    protected function addSize(array $fields): ProductSize
    {
        return ProductSize::create(['product_id' => $this->product->id] + $fields)->refresh();
    }

    /** @param list<array<string, mixed>> $lines product lines, `product_id` and `qty` filled in */
    protected function order(array $lines, array $over = []): TestResponse
    {
        return $this->postJson('/api/orders', array_merge([
            'client_ref' => (string) Str::uuid(),
            'customer' => ['name' => 'سلمى علي', 'phone' => '01012345678', 'governorate' => 'القاهرة'],
            'items' => array_map(fn (array $l) => $l + ['kind' => 'product', 'product_id' => $this->product->id, 'qty' => 1], $lines),
        ], $over));
    }

    protected function placed(array $lines, array $over = []): Order
    {
        $this->order($lines, $over)->assertCreated();

        return Order::query()->latest('id')->first();
    }

    protected function moveTo(Order $order, OrderStatus $to): void
    {
        app(OrderStatusChanger::class)->change($order, $to, null);
    }

    protected function owner(): User
    {
        return User::query()->first() ?? User::factory()->create();
    }

    /** @return array<string, mixed> the product as the store reads it */
    protected function inStore(): array
    {
        return collect($this->getJson('/api/catalog')->json('products'))->firstWhere('id', $this->product->id);
    }

    protected function stock(ProductSize $size): ?int
    {
        return ProductSize::withTrashed()->find($size->id)->stock;
    }
}
