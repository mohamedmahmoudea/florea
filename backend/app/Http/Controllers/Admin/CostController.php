<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\OrderItem;
use App\Models\Product;
use App\Reports\Words;
use App\Services\Attention;
use App\Support\Fmt;
use App\Support\ProductNeeds;
use App\Support\ProductSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * «اكتب التكلفة»: the products without a cost, fifty at a time, each with one field. It writes a cost only where there is none, and
 * nothing else: an old order keeps the cost of its day (OrderPlacer copies it), and the store never hears of it.
 */
class CostController extends Controller
{
    public const PER_PAGE = 50;

    public function index(Request $request)
    {
        $f = $this->filters($request);
        $words = ProductSearch::words($f['q']);
        $all = $this->without($f['hidden'] !== '')->with(['category', 'sizes'])->orderBy('sort')->orderBy('id')->get();
        $found = $all->filter(fn (Product $p) => ($f['cat'] === '' || $p->category_id === $f['cat']) && ProductSearch::matches($p, $words))->values();
        // what was saved leaves the list, so the page it was on may be gone
        $page = min(max(1, $request->integer('page')), max(1, (int) ceil($found->count() / self::PER_PAGE)));

        return view('admin.costs', [
            'tab' => 'products', 'f' => $f,
            'products' => (new LengthAwarePaginator($found->forPage($page, self::PER_PAGE)->values(), $found->count(), self::PER_PAGE, $page, ['path' => url('/admin/costs')]))->appends(array_filter($f)),
            'total' => $all->count(),
            'hiddenCount' => $f['hidden'] === '' ? $this->without(true)->count() : 0,
            'categories' => Category::query()->whereIn('id', $all->pluck('category_id')->unique())->orderBy('sort')->orderBy('id')->get(['id', 'name_ar']),
            'oldPieces' => (int) OrderItem::query()->costable()->sum('qty'),
        ]);
    }

    public function update(Request $request)
    {
        $typed = array_filter(
            array_map(fn ($v) => is_string($v) ? trim((string) Fmt::latin($v)) : $v, (array) $request->input('costs')),
            fn ($v) => $v !== null && $v !== ''
        );
        $request->merge(['costs' => $typed]);
        $back = url('/admin/costs').(($q = http_build_query(array_filter($this->filters($request) + ['page' => $request->integer('page')]))) !== '' ? '?'.$q : '');
        if ($typed === []) {
            return redirect($back)->with('error', 'ماكتبتش تكلفة لأي منتج.');
        }
        $request->validate(
            ['costs' => ['array', 'max:500'], 'costs.*' => ['integer', 'between:0,'.Product::MAX_COST]],
            ['costs.*' => 'التكلفة رقم صحيح من غير كسور، لحد '.number_format(Product::MAX_COST).'.']
        );

        // past the model on purpose: a cost changes nothing a customer sees, so the store's pages are not written again
        $saved = DB::transaction(fn () => array_sum(array_map(
            fn (string $id, $cost) => Product::query()->whereKey($id)->whereNull('cost')->toBase()->update(['cost' => (int) $cost]),
            array_map(strval(...), array_keys($typed)), $typed
        )));
        Attention::forget();
        $left = $this->without(false)->count();

        return redirect($back)->with('status', Fmt::digits('اتحفظت تكلفة '.Words::products($saved).'. '
            .($left ? 'فاضل '.Words::products($left).' من غير تكلفة.' : 'كده كل المنتجات الظاهرة ليها تكلفة.')));
    }

    /** The products on sale with no cost, which is what the alert counts; or the hidden ones, for whoever wants to finish them too. */
    private function without(bool $hidden): Builder
    {
        $query = Product::query();
        if (! $hidden) {
            return tap($query, fn (Builder $q) => ProductNeeds::apply($q, 'cost'));
        }

        ProductNeeds::noCost($query);

        return $query->whereNotIn('id', tap(Product::query()->select('id'), fn (Builder $q) => ProductNeeds::onSale($q)));
    }

    /** @return array{q: string, cat: string, hidden: string} */
    private function filters(Request $request): array
    {
        $text = fn (string $k) => is_string($v = $request->input($k)) ? mb_substr(trim($v), 0, 120) : '';

        return ['q' => $text('q'), 'cat' => $text('cat'), 'hidden' => $text('hidden') === '1' ? '1' : ''];
    }
}
