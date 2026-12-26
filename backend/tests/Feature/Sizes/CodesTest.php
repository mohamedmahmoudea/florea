<?php

namespace Tests\Feature\Sizes;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Setting;
use App\Services\Family\FamilyToken;
use App\Support\MonthlyCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Family\FamilyFixtures;
use Tests\TestCase;

/** A family code and the month's code over a bag with sizes: both are worked out from the size's price, never the product's 590. */
class CodesTest extends TestCase
{
    use FamilyFixtures, RefreshDatabase, SizeFixtures {
        FamilyFixtures::setUp as familySetUp;
    }

    private const PIECES = ['kind' => 'product', 'product_id' => 'bouquet-tulip', 'qty' => 1];

    protected function setUp(): void
    {
        $this->familySetUp();
        $this->sizedProduct(['custom_size' => ['on' => true, 'mode' => 'area', 'per' => 600, 'min' => 100, 'extra' => 20]]);
    }

    private function token(): string
    {
        return FamilyToken::sign(['v' => 1, 'iss' => 'rafeeq', 'aud' => 'florea', 'offer' => 5, 'rev' => 2, 'jti' => FamilyToken::jti(), 'iat' => self::NOW - 100, 'exp' => self::NOW + 100000]);
    }

    /** @return array<string, array{0: list<array<string, mixed>>, 1: int}> the bag, and what it adds up to */
    private function bags(): array
    {
        return [
            'one size, twice' => [[['size_id' => $this->medium->id, 'qty' => 2] + self::PIECES], 600],
            'a special size' => [[['custom_size' => ['length' => 100, 'width' => 100]] + self::PIECES], 620],
            'both' => [[['size_id' => $this->large->id] + self::PIECES, ['custom_size' => ['length' => 50.5, 'width' => 100]] + self::PIECES], 773],
        ];
    }

    public function test_a_family_code_is_quoted_and_taken_on_the_prices_of_the_sizes(): void
    {
        $this->familyOn();
        foreach ($this->bags() as $what => [$items, $total]) {
            $token = $this->token();
            $quote = $this->postJson('/api/family/quote', ['token' => $token, 'items' => $items])->assertOk();
            $this->assertSame([$total, 50, $total - 50], [$quote->json('items_total'), $quote->json('discount'), $quote->json('total')], $what);
            // the order is taken at the very numbers the quote gave
            $this->order($items, ['family' => ['token' => $token, 'items_total' => $total, 'discount' => 50]])->assertCreated()->assertJsonPath('items_total', $total)->assertJsonPath('deposit_due', $quote->json('deposit_due'));
        }
        // the small one is under the offer's 500, though the product itself is over it; and a line that can't be priced counts nothing
        $this->postJson('/api/family/quote', ['token' => $this->token(), 'items' => [['size_id' => $this->small->id] + self::PIECES]])->assertUnprocessable();
        $this->postJson('/api/family/quote', ['token' => $this->token(), 'items' => [self::PIECES]])->assertUnprocessable();
        $this->postJson('/api/family/quote', ['token' => $this->token(), 'items' => [['custom_size' => ['length' => 0, 'width' => 5]] + self::PIECES]])->assertJsonValidationErrors('items.0.custom_size.length');
    }

    public function test_the_months_code_is_taken_on_the_prices_of_the_sizes(): void
    {
        Setting::current()->update(['monthly' => MonthlyCode::normalize(['enabled' => true, 'min_subtotal' => 500])]);
        $offer = MonthlyCode::term(MonthlyCode::on(Setting::current()));
        foreach (array_values($this->bags()) as $n => [$items, $total]) {
            $customer = Customer::create(['name' => 'سلمى علي', 'phone' => '0101234567'.$n, 'password' => 'ward-1234']);
            $customer->forceFill(['created_at' => now()->subWeeks(3)])->saveQuietly();
            $auth = ['Authorization' => 'Bearer '.$this->postJson('/api/account/login', ['phone' => $customer->phone, 'password' => 'ward-1234'])->assertOk()->json('token')];
            $this->app['auth']->forgetGuards();
            $body = fn (int $sum) => ['client_ref' => (string) str()->uuid(), 'customer' => ['name' => 'سلمى علي', 'phone' => '01012345678', 'governorate' => 'القاهرة'],
                'items' => $items, 'monthly' => ['code' => $offer['code'], 'items_total' => $sum, 'discount' => 20]];

            $this->postJson('/api/orders', $body(590), $auth)->assertJsonValidationErrors('monthly_total'); // the product's own price is not what it costs
            $this->postJson('/api/orders', $body($total), $auth)->assertCreated();
            $this->assertSame($total - 20, Order::withMoney()->latest('id')->first()->total());
        }
        $this->assertSame([1, 0], [$this->stock($this->medium), $this->stock($this->large)]); // a refused order took nothing
    }
}
