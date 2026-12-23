<?php

namespace Tests\Feature\Admin;

use App\Models\StaffNotice;
use App\Models\UnfinishedForm;
use App\Models\User;
use App\Support\Unfinished;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** «ما كمّلوش»: who shows, reaching them, and deleting their details. */
class UnfinishedPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    private function form(array $data = []): UnfinishedForm
    {
        static $n = 0;

        return UnfinishedForm::create($data + ['visitor' => 'v'.++$n, 'stage' => 'checkout', 'name' => 'سارة تجربة', 'phone' => '0100000'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'typed_at' => now()->subHours(2)]);
    }

    public function test_the_page_shows_who_went_quiet_with_where_they_stopped(): void
    {
        $first = $this->form(['governorate' => 'الجيزة', 'email' => 'sara@example.com', 'items' => [['name' => 'بوكيه <توليب>', 'colors' => 'وردي', 'qty' => 3]]]);
        $this->form(['typed_at' => now()->subMinutes(5), 'name' => 'لسه بيكتب']);
        $this->form(['typed_at' => now()->subDays(40), 'name' => 'من زمان']);
        $this->form(['contacted_at' => now(), 'name' => 'كلّمناه قبل كده', 'typed_at' => now()->subHours(5), 'stage' => 'register']);

        $this->get('/admin/unfinished')->assertOk()
            ->assertViewHas('forms', fn ($f) => $f->total() === 2)
            ->assertViewHas('counts', fn ($c) => $c === ['' => 2, 'waiting' => 1, 'contacted' => 1])
            ->assertSeeInOrder(['ما كمّلوش', 'سارة تجربة', 'من ساعتين', $first->phone, 'الجيزة', 'إتمام الطلب', '٣ قطع في الشنطة', 'بوكيه <توليب>', 'اتكلمنا معاه ✓', 'كلّمناه قبل كده'])
            ->assertSee('https://wa.me/2'.$first->phone)->assertSee('tel:'.$first->phone)->assertSee('mailto:sara@example.com')
            ->assertDontSee('لسه بيكتب')->assertDontSee('من زمان');
        $this->get('/admin/unfinished?state=contacted')->assertSee('كلّمناه قبل كده')->assertDontSee('سارة تجربة');
        $this->get('/admin/unfinished?state=waiting')->assertSee('سارة تجربة')->assertDontSee('كلّمناه قبل كده');
        $this->get('/admin/unfinished?q='.$first->phone)->assertViewHas('forms', fn ($f) => $f->total() === 1);
        $this->get('/admin/unfinished?q=sara@example.com')->assertViewHas('forms', fn ($f) => $f->total() === 1);
        $this->get('/admin/unfinished?q=%25')->assertSee('مفيش حد بالبحث أو الفلتر ده.');
        $this->get('/admin/unfinished?q[]=x&state[]=y')->assertOk();
    }

    public function test_it_is_in_the_menu_with_its_count(): void
    {
        $this->form();
        $this->form(['contacted_at' => now()]);
        $this->getJson('/admin/badge')->assertJsonPath('unfinished', 1);
        $this->get('/admin/unfinished')->assertSee('data-badge="unfinished"', false)->assertSee('data-badge="notices"', false);
        $this->get('/admin/more')->assertSeeInOrder(['العملاء', 'ما كمّلوش', 'الأرباح']);
    }

    public function test_reached_and_back_and_deleted(): void
    {
        $form = $this->form();
        Unfinished::sweep();
        $this->assertSame(1, StaffNotice::count());

        $url = '/admin/unfinished/'.$form->id;
        $this->from(url('/admin/unfinished?state=waiting'))->put($url, ['contacted' => 1])->assertRedirect('/admin/unfinished?state=waiting')->assertSessionHas('status');
        $this->assertNotNull($form->fresh()->contacted_at);
        $this->assertSame(0, StaffNotice::count());
        $this->putJson($url, ['contacted' => 0])->assertOk()->assertJsonStructure(['redirect']);
        $this->assertNull($form->fresh()->contacted_at);
        $this->putJson($url, [])->assertUnprocessable();

        $this->deleteJson($url)->assertOk();
        $this->assertSame(0, UnfinishedForm::count());
        // it can go by itself while the list is open: said, not a 404
        $this->deleteJson($url)->assertOk()->assertJsonPath('message', fn ($m) => str_contains($m, 'مبقاش في القايمة'));
        $this->put($url, ['contacted' => 1])->assertRedirect('/admin/unfinished?state=waiting')->assertSessionHas('status');
    }

    public function test_the_pages_go_twenty_at_a_time(): void
    {
        for ($i = 0; $i < 21; $i++) {
            $this->form();
        }
        $this->get('/admin/unfinished')->assertSee('صفحة ١ من ٢')->assertSee('التالي');
        $this->get('/admin/unfinished?page=9')->assertRedirect();
    }

    public function test_its_report_is_what_the_page_shows(): void
    {
        $this->form(['name' => '=cmd|x', 'items' => [['name' => 'بوكيه', 'colors' => null, 'qty' => 2]]]);
        $this->form(['contacted_at' => now(), 'name' => 'حد تاني']);
        $this->get('/admin/unfinished')->assertDontSee('name="period"', false)->assertSee('/admin/reports/unfinished', false);
        foreach (['xlsx' => 'spreadsheetml', 'pdf' => 'pdf'] as $format => $type) {
            $res = $this->get('/admin/reports/unfinished?state=waiting&format='.$format)->assertOk();
            $this->assertStringContainsString($type, (string) $res->headers->get('Content-Type'));
        }
    }

    public function test_guests_see_nothing(): void
    {
        $form = $this->form();
        auth()->logout();
        $this->get('/admin/unfinished')->assertRedirect();
        $this->putJson('/admin/unfinished/'.$form->id, ['contacted' => 1])->assertUnauthorized();
        $this->deleteJson('/admin/unfinished/'.$form->id)->assertUnauthorized();
        $this->get('/admin/reports/unfinished?format=xlsx')->assertRedirect();
        $this->assertNull($form->fresh()->contacted_at);
    }
}
