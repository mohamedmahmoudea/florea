<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\Responds;
use App\Http\Controllers\Controller;
use App\Models\UnfinishedForm;
use App\Reports\Kit\Download;
use App\Reports\UnfinishedReport;
use App\Support\CustomerSearch;
use App\Support\Notices;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** «ما كمّلوش»: who typed their details and never sent them, to be reached or deleted. */
class UnfinishedController extends Controller
{
    use Responds;

    public const STATES = ['waiting' => 'لسه', 'contacted' => 'اتكلمنا معاه'];

    public function index(Request $request)
    {
        $f = $this->filters($request);
        $forms = $this->query($f)->latest('typed_at')->latest('id')->paginate(20)->withQueryString();
        if ($forms->isEmpty() && $forms->currentPage() > 1) {
            return redirect($forms->url($forms->lastPage())); // the last one of its page was just deleted
        }

        return view('admin.unfinished', [
            'tab' => 'unfinished',
            'forms' => $forms,
            'f' => $f,
            'lines' => $this->lines($f),
            'counts' => ['' => UnfinishedForm::query()->visible()->count(), 'waiting' => UnfinishedForm::query()->visible()->waiting()->count(), 'contacted' => UnfinishedForm::query()->visible()->whereNotNull('contacted_at')->count()],
        ]);
    }

    public function report(Request $request): Response
    {
        $f = $this->filters($request);

        return Download::from($request, UnfinishedReport::make($this->query($f), $this->lines($f)));
    }

    /** «اتكلمنا معاه ✓», and back. */
    public function contacted(Request $request, int $form)
    {
        $on = (bool) $request->validate(['contacted' => ['required', 'boolean']])['contacted'];
        if (($form = UnfinishedForm::query()->find($form)) === null) {
            return $this->gone($request);
        }
        $form->update(['contacted_at' => $on ? now() : null]);
        if ($on) {
            Notices::forget('unfinished', (string) $form->id);
        }

        return $this->back($request, $on ? 'اتعلّم إنك كلمت '.$form->who().'.' : 'رجع «لسه».');
    }

    public function destroy(Request $request, int $form)
    {
        if (($form = UnfinishedForm::query()->find($form)) === null) {
            return $this->gone($request);
        }
        $form->delete();

        return $this->back($request, 'اتمسحت بيانات '.$form->who().'.');
    }

    /** The list on the screen can be old: an order or an account clears its row by itself. */
    private function gone(Request $request)
    {
        return $this->back($request, 'كمّل طلبه أو حسابه، أو بياناته اتمسحت قبل كده. مبقاش في القايمة.');
    }

    /** The list as it was: same search, filter and page. */
    private function back(Request $request, string $message)
    {
        $to = (string) $request->headers->get('referer');

        return $this->done($request, $message, str_starts_with($to, url('/admin/unfinished')) ? $to : url('/admin/unfinished'));
    }

    /** @return array{q: string, state: string} */
    private function filters(Request $request): array
    {
        [$q, $state] = [$request->query('q'), $request->query('state')];

        return ['q' => is_string($q) ? mb_substr(trim($q), 0, 120) : '', 'state' => is_string($state) && isset(self::STATES[$state]) ? $state : ''];
    }

    /** @return list<array{0: string, 1: string}> the filters in words, for the report */
    private function lines(array $f): array
    {
        return array_values(array_filter([
            $f['q'] !== '' ? ['بحث', '«'.$f['q'].'»'] : null,
            $f['state'] !== '' ? ['الحالة', self::STATES[$f['state']]] : null,
        ]));
    }

    private function query(array $f): Builder
    {
        return UnfinishedForm::query()->visible()
            ->when($f['q'] !== '', fn (Builder $q) => $q->where(function (Builder $w) use ($f) {
                CustomerSearch::accounts($w, $f['q']); // the name or the number, as the accounts page finds them
                $w->orWhere('email', 'like', '%'.addcslashes($f['q'], '%_\\').'%');
            }))
            ->when($f['state'] === 'waiting', fn (Builder $q) => $q->waiting())
            ->when($f['state'] === 'contacted', fn (Builder $q) => $q->whereNotNull('contacted_at'));
    }
}
