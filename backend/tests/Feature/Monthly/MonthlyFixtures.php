<?php

namespace Tests\Feature\Monthly;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Setting;
use App\Support\MonthlyCode;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** The month's code switched on, in the middle of December 2026, with one bouquet of 590. */
trait MonthlyFixtures
{
    protected const TULIP = 590;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('florea:import-catalog');
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->at('2026-12-15 12:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** Cairo time. */
    protected function at(string $time): void
    {
        Carbon::setTestNow(Carbon::parse($time, 'Africa/Cairo'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse($time, 'Africa/Cairo'));
    }

    protected function on(array $over = []): void
    {
        Setting::current()->update(['monthly' => MonthlyCode::normalize(array_replace_recursive(['enabled' => true], $over))]);
    }

    /** An account three weeks old. */
    protected function customer(array $over = []): Customer
    {
        static $n = 0;
        $n++;
        $c = Customer::create($over + ['name' => 'سلمى علي', 'phone' => '0101234'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'password' => 'ward-1234']);
        $c->forceFill(['created_at' => $over['created_at'] ?? now()->subWeeks(3)])->saveQuietly();

        return $c;
    }

    /** @return array<string, string> the headers of a signed-in account */
    protected function auth(Customer $c): array
    {
        return ['Authorization' => 'Bearer '.$this->postJson('/api/account/login', ['phone' => $c->phone, 'password' => 'ward-1234'])->assertOk()->json('token')];
    }

    /** A bag of $qty bouquets, with the code when $monthly is given. */
    protected function order(?Customer $c, ?array $monthly = [], int $qty = 1, array $over = []): TestResponse
    {
        $total = self::TULIP * $qty;

        return $this->postJson('/api/orders', $over + [
            'client_ref' => (string) Str::uuid(), 'customer' => ['name' => 'سلمى علي', 'phone' => '01012345678', 'governorate' => 'القاهرة'],
            'items' => [['kind' => 'product', 'product_id' => 'bouquet-tulip', 'qty' => $qty]],
        ] + ($monthly === null ? [] : ['monthly' => $monthly + ['code' => 'DECEMBER', 'items_total' => $total, 'discount' => 20]]), $c ? $this->auth($c) : []);
    }

    protected function placed(TestResponse $r): Order
    {
        return Order::withMoney()->where('code', $r->assertSuccessful()->json('code'))->sole();
    }
}
