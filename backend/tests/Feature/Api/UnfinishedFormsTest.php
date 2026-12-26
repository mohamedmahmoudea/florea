<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\Order;
use App\Models\StaffNotice;
use App\Models\UnfinishedForm;
use App\Models\User;
use App\Support\Unfinished;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** What is typed in the order and new-account forms and never sent: kept, joined, and cleared again. */
class UnfinishedFormsTest extends TestCase
{
    use RefreshDatabase;

    private const HERE = 'aaaaaaaa-1111-4111-8111-aaaaaaaaaaaa';

    private const ELSEWHERE = 'bbbbbbbb-2222-4222-8222-bbbbbbbbbbbb';

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('florea:import-catalog');
    }

    private function type(array $data = [], array $headers = []): TestResponse
    {
        $res = $this->postJson('/api/unfinished', $data + ['visitor' => self::HERE, 'stage' => 'checkout', 'phone' => '01000000001'], $headers)->assertNoContent();
        $this->assertSame('', $res->getContent());

        return $res;
    }

    private function place(array $customer = [], array $over = []): TestResponse
    {
        return $this->postJson('/api/orders', $over + [
            'client_ref' => (string) Str::uuid(),
            'customer' => $customer + ['name' => 'منى تجربة', 'phone' => '01000000001', 'governorate' => 'القاهرة'],
            'items' => [['kind' => 'product', 'product_id' => 'bouquet-tulip', 'qty' => 1]],
        ])->assertCreated();
    }

    private function register(array $over = []): TestResponse
    {
        return $this->postJson('/api/account/register', $over + ['name' => 'منى تجربة', 'phone' => '01000000001', 'password' => 'ward-1234'])->assertCreated();
    }

    public function test_keeps_the_details_and_the_shops_own_names_for_what_is_in_the_bag(): void
    {
        $this->type([
            'name' => ' سارة تجربة ', 'phone' => '٠١٠ ٠٠٠٠ ٠٠٠١', 'email' => 'Sara@Example.com', 'governorate' => 'الجيزة',
            'items' => [['id' => 'bouquet-tulip', 'qty' => 2, 'colors' => 'وردي', 'name' => '<b>مزوّر</b>'], ['id' => 'not-a-product', 'qty' => 1], 'x', ['type' => 'bouquets', 'qty' => 9999, 'colors' => ['x']]],
        ]);

        $f = UnfinishedForm::sole();
        $this->assertSame(['سارة تجربة', '01000000001', 'checkout', 'الجيزة'], [$f->name, $f->phone, $f->stage, $f->governorate]);
        $this->assertSame('sara@example.com', strtolower($f->email));
        $this->assertCount(2, $f->items);
        $this->assertSame(2, $f->items[0]['qty']);
        $this->assertSame('وردي', $f->items[0]['colors']);
        $this->assertStringContainsString('توليب', $f->items[0]['name']);
        $this->assertStringStartsWith('هدية مخصوصة: ', $f->items[1]['name']);
        $this->assertSame([20, null], [$f->items[1]['qty'], $f->items[1]['colors']]);
        $this->assertStringNotContainsString('مزوّر', json_encode($f->items, JSON_UNESCAPED_UNICODE));
    }

    public function test_the_size_is_kept_in_front_of_the_colours_as_one_short_line(): void
    {
        $line = fn (array $over) => ['id' => 'bouquet-tulip', 'qty' => 1] + $over;
        $this->type(['items' => [
            $line(['size' => ' كبير ', 'colors' => 'وردي']), $line(['size' => "خاص 120 × 80\n سم"]), $line(['colors' => 'أحمر']),
            $line(['size' => ['x'], 'colors' => '']), $line(['size' => str_repeat('م', 500)]), $line(['size' => '<b>x</b>']),
        ]]);

        $colors = array_column(UnfinishedForm::sole()->items, 'colors');
        $this->assertSame(['المقاس: كبير، وردي', 'المقاس: خاص 120 × 80 سم', 'أحمر', null, 'المقاس: '.str_repeat('م', 80), 'المقاس: <b>x</b>'], $colors);
        UnfinishedForm::query()->update(['typed_at' => now()->subHours(2)]);
        $this->actingAs(User::factory()->create())->get('/admin/unfinished')->assertOk()
            ->assertSee('(المقاس: كبير، وردي)')->assertSee('(المقاس: <b>x</b>)')->assertDontSee('<b>x</b>', false);
    }

    public function test_the_browsers_key_is_kept_as_a_hash_and_must_look_like_one(): void
    {
        $this->type();
        $this->assertSame(hash('sha256', self::HERE), UnfinishedForm::sole()->visitor);

        foreach ([null, '', 'short', str_repeat('a', 65), self::HERE."\n", '../../etc/passwd-0000000000', [self::HERE], 12345678901234567890] as $bad) {
            $this->type(['visitor' => $bad, 'phone' => '01000000002']);
        }
        $this->assertSame(1, UnfinishedForm::count());
        $this->getJson('/api/unfinished?visitor='.self::HERE)->assertStatus(405); // nothing here can be read
    }

    public function test_a_known_email_does_not_clear_the_row_of_another_number(): void
    {
        $this->place(['email' => 'mona@example.com']);
        $this->type(['phone' => '01000000009']);
        $this->type(['phone' => '01000000009', 'email' => 'mona@example.com', 'visitor' => self::ELSEWHERE]);
        $this->assertSame('01000000009', UnfinishedForm::sole()->phone);
    }

    public function test_a_password_a_note_a_card_a_photo_and_the_map_are_never_kept(): void
    {
        $this->type([
            'password' => 'secret-pass', 'notes' => 'ملاحظة خاصة', 'wanted_date' => '2031-05-05', 'map_url' => 'https://maps.google.com/?q=30.1,31.2', 'payment' => '4242424242424242',
            'items' => [['id' => 'bouquet-tulip', 'qty' => 1, 'card_text' => 'كلام الكارت', 'photo' => 'pending/secret.webp']],
        ]);
        $row = json_encode(array_map(fn ($v) => is_string($v) ? (json_decode($v, true) ?? $v) : $v, UnfinishedForm::sole()->getAttributes()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        foreach (['secret-pass', 'ملاحظة خاصة', '2031-05-05', 'maps.google', '4242', 'كلام الكارت', 'secret.webp'] as $secret) {
            $this->assertStringNotContainsString($secret, $row);
        }
    }

    public function test_nothing_is_kept_without_a_real_number_or_email_or_from_a_robot(): void
    {
        $this->type(['phone' => '', 'name' => 'سارة']);
        $this->type(['phone' => '0100000']);
        $this->type(['phone' => '', 'email' => 'sara@']);
        $this->type(['website' => 'http://spam.example']);
        $this->type(['phone' => ['01000000001']]);
        $this->assertSame(0, UnfinishedForm::count());

        $this->type(['phone' => '', 'email' => 'sara@example.com', 'name' => str_repeat('س', 500), 'governorate' => 'مكان مش موجود', 'stage' => 'nope', 'items' => 'nope']);
        $f = UnfinishedForm::sole();
        $this->assertSame([80, 'checkout', null, null], [mb_strlen($f->name), $f->stage, $f->governorate, $f->items]);
    }

    public function test_one_row_for_one_person_and_an_empty_box_erases_nothing(): void
    {
        $this->type(['name' => 'سارة', 'governorate' => 'الجيزة']);
        $this->type(['name' => '', 'phone' => '01100000001', 'stage' => 'register']);
        $f = UnfinishedForm::sole();
        $this->assertSame(['سارة', '01100000001', 'register', 'الجيزة'], [$f->name, $f->phone, $f->stage, $f->governorate]);

        $this->type(['visitor' => self::ELSEWHERE, 'phone' => '01100000001', 'name' => 'سارة تجربة', 'email' => 'sara@example.com']);
        $f = UnfinishedForm::sole();
        $this->assertSame(['سارة تجربة', 'الجيزة', 'sara@example.com'], [$f->name, $f->governorate, $f->email]);
    }

    public function test_two_rows_of_one_person_become_one(): void
    {
        $this->type(['name' => 'سارة', 'governorate' => 'الجيزة']);
        $this->type(['visitor' => self::ELSEWHERE, 'phone' => '', 'email' => 'sara@example.com']);
        $this->assertSame(2, UnfinishedForm::count());
        $this->type(['visitor' => self::ELSEWHERE, 'email' => 'sara@example.com']); // now the same number too
        $f = UnfinishedForm::sole();
        $this->assertSame(['سارة', '01000000001', 'sara@example.com', 'الجيزة'], [$f->name, $f->phone, $f->email, $f->governorate]);
    }

    public function test_typing_again_after_being_reached_makes_it_new_again(): void
    {
        $this->type();
        UnfinishedForm::sole()->update(['contacted_at' => now(), 'notified_at' => now()]);
        $this->type(['name' => 'سارة']);
        $this->assertNull(UnfinishedForm::sole()->contacted_at);
        $this->assertNull(UnfinishedForm::sole()->notified_at);
    }

    public function test_an_order_from_this_browser_clears_it_even_with_another_number(): void
    {
        $this->type(['phone' => '01100000001']);
        $this->place(over: ['visitor' => self::HERE]);
        $this->assertSame(0, UnfinishedForm::count());
    }

    public function test_an_order_is_taken_whatever_its_key_looks_like(): void
    {
        foreach ([['x'], 'no', null] as $bad) {
            $this->place(over: ['visitor' => $bad]);
        }
        $this->assertSame(3, Order::count());
    }

    public function test_an_order_or_an_account_made_anywhere_clears_that_number_and_its_notice(): void
    {
        $this->type();
        $this->travel(31)->minutes();
        Cache::flush();
        Unfinished::sweep();
        $this->assertSame(1, StaffNotice::where('type', 'unfinished')->count());
        $this->register();
        $this->assertSame(0, UnfinishedForm::count());
        $this->assertSame(0, StaffNotice::where('type', 'unfinished')->count());

        $this->type(['phone' => '', 'email' => 'sara@example.com', 'visitor' => self::ELSEWHERE]);
        $this->assertSame(1, UnfinishedForm::count());
        Order::factory()->create(['phone' => '01200000001', 'email' => 'sara@example.com']); // typed in the dashboard
        $this->assertSame(0, UnfinishedForm::count());
    }

    public function test_signing_in_or_up_clears_what_this_browser_typed_with_another_number(): void
    {
        $this->type(['phone' => '01100000001', 'stage' => 'register']);
        $this->register(['visitor' => self::HERE]);
        $this->assertSame(0, UnfinishedForm::count());

        $this->type(['phone' => '01100000001']);
        $this->postJson('/api/account/login', ['phone' => '01000000001', 'password' => 'ward-1234', 'visitor' => self::HERE])->assertOk();
        $this->assertSame(0, UnfinishedForm::count());
    }

    public function test_a_known_number_is_not_kept_its_row_goes_and_the_answer_is_the_same(): void
    {
        $this->type(['phone' => '01100000001']);
        $this->place(['phone' => '01000000001', 'email' => 'mona@example.com']);
        $known = $this->type(['phone' => '01000000001']); // she turned out to be a customer
        $this->assertSame(0, UnfinishedForm::count());
        $this->type(['phone' => '01200000001', 'email' => 'mona@example.com']);
        $this->assertSame(0, UnfinishedForm::count());

        $new = $this->type(['phone' => '01100000001']);
        $ignored = $this->type(['phone' => 'x', 'visitor' => 'x']);
        foreach ([$known, $ignored] as $other) {
            $this->assertSame($new->getStatusCode(), $other->getStatusCode());
            $this->assertSame(array_keys($new->headers->all()), array_keys($other->headers->all()));
        }
        $this->assertSame(['01100000001'], UnfinishedForm::pluck('phone')->all());
    }

    public function test_someone_signed_in_is_not_kept(): void
    {
        $token = $this->register()->json('token');
        $this->type(['phone' => '01100000001'], ['Authorization' => 'Bearer '.$token]);
        $this->assertSame(0, UnfinishedForm::count());
        $this->assertSame(1, Customer::count());

        // what this browser had left before goes with it
        UnfinishedForm::create(['visitor' => hash('sha256', self::HERE), 'stage' => 'checkout', 'phone' => '01100000001', 'typed_at' => now()]);
        $this->type(['phone' => ''], ['Authorization' => 'Bearer '.$token]);
        $this->assertSame(0, UnfinishedForm::count());
    }

    public function test_a_failure_here_never_stops_an_order_or_an_account_and_tells_the_visitor_nothing(): void
    {
        $this->type(['phone' => '01100000001']);
        Schema::drop('unfinished_forms');

        $this->type(); // still the same empty 204
        $this->place(over: ['visitor' => self::HERE]);
        $this->register(['phone' => '01500000001', 'visitor' => self::HERE]);
        $this->assertSame([1, 1], [Order::count(), Customer::count()]);
    }

    public function test_the_bell_being_broken_never_stops_an_order(): void
    {
        Schema::drop('staff_notices');
        $this->place();
        Order::sole()->delete();
        $this->assertSame(0, Order::count());
    }

    public function test_what_was_written_while_the_order_was_going_in_is_cleared_too(): void
    {
        Order::created(fn () => UnfinishedForm::create(['visitor' => 'x', 'stage' => 'checkout', 'phone' => '01000000001', 'typed_at' => now()]));
        $this->place();
        $this->assertSame(0, UnfinishedForm::count());
    }

    public function test_an_order_that_went_in_while_the_details_were_being_written_clears_them(): void
    {
        $order = null;
        UnfinishedForm::created(function () use (&$order) {
            $order ??= Order::withoutEvents(fn () => Order::factory()->create(['phone' => '01000000001']));
        });
        $this->type();
        $this->assertNotNull($order);
        $this->assertSame(0, UnfinishedForm::count());
    }

    public function test_thirty_days_later_the_details_are_deleted_on_their_own(): void
    {
        $this->type();
        $this->travel(UnfinishedForm::KEEP_DAYS + 1)->days();
        Cache::flush();
        $this->getJson('/api/catalog')->assertOk();
        $this->assertSame(0, UnfinishedForm::count());
    }

    public function test_the_forms_send_is_limited_and_says_the_same(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->type(['phone' => '']);
        }
        $this->type(); // the 21st of this browser in one minute
        $this->assertSame(0, UnfinishedForm::count());
        $this->type(['visitor' => self::ELSEWHERE]);
        $this->assertSame(1, UnfinishedForm::count());

        // a new key each time does not go round it: 200 an hour from one address
        for ($i = 0; $i < 200; $i++) {
            $this->type(['visitor' => (string) Str::uuid(), 'phone' => '']);
        }
        $this->type(['visitor' => (string) Str::uuid(), 'phone' => '01200000001']);
        $this->assertSame(1, UnfinishedForm::count());
    }

    /** A JSON POST with keepalive asks first (preflight): the store gets a yes, anyone else does not. */
    public function test_the_store_may_send_it_from_its_own_address_and_nobody_else(): void
    {
        $origin = config('cors.allowed_origins')[0];
        $ask = fn (string $from) => $this->call('OPTIONS', '/api/unfinished', server: [
            'HTTP_ORIGIN' => $from, 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST', 'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type',
        ]);

        $yes = $ask($origin)->assertNoContent();
        $this->assertSame($origin, $yes->headers->get('Access-Control-Allow-Origin'));
        $this->assertStringContainsString('POST', (string) $yes->headers->get('Access-Control-Allow-Methods'));
        $this->assertStringContainsStringIgnoringCase('content-type', (string) $yes->headers->get('Access-Control-Allow-Headers'));
        $this->assertNull($yes->headers->get('Access-Control-Allow-Credentials'));
        $this->assertNull($ask('https://evil.example')->headers->get('Access-Control-Allow-Origin'));

        $this->assertSame($origin, $this->type([], ['Origin' => $origin])->headers->get('Access-Control-Allow-Origin'));
    }
}
