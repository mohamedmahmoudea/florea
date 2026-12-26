<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Reports\CustomersReport;
use App\Reports\Kit\Download;
use App\Reports\Kit\Report;
use App\Reports\OrderInvoice;
use App\Reports\OrdersReport;
use App\Reports\Period;
use App\Reports\ProductsReport;
use App\Reports\ProfitFigures;
use App\Reports\ProfitReport;
use App\Reports\Words;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/** The files behind the «تقرير» buttons (?period=…&format=pdf|xlsx with the page's own filters), the order's invoice, and the «الأرباح» page. */
class ReportController extends Controller
{
    public function orders(Request $request): Response
    {
        $f = $this->text($request, ['q', 'status', 'source', 'due', 'price']);
        $f['status'] = OrderStatus::tryFrom($f['status'])?->value ?? '';
        $f['source'] = OrderSource::tryFrom($f['source'])?->value ?? '';

        return $this->download($request, '/admin/orders', fn (Period $p) => OrdersReport::make($p, $f));
    }

    public function customers(Request $request): Response
    {
        $f = $this->text($request, ['q', 'accounts']);

        return $this->download($request, '/admin/customers', fn (Period $p) => CustomersReport::make($p, $f));
    }

    public function products(Request $request): Response
    {
        $f = $this->text($request, ['q', 'cat', 'discount', 'need']);
        $f['discount'] = in_array($f['discount'], ['on', 'off'], true) ? $f['discount'] : '';

        return $this->download($request, '/admin/products', fn (Period $p) => ProductsReport::make($p, $f));
    }

    public function profit(Request $request): Response
    {
        return $this->download($request, '/admin/profit', fn (Period $p) => ProfitReport::make(new ProfitFigures($p)));
    }

    public function invoice(int $order): Response
    {
        $order = Order::query()->withMoney()->with('items')->findOrFail($order);

        return Download::file(OrderInvoice::pdf($order), config('brand.slug').'-invoice-'.$order->code.'.pdf');
    }

    /** «الأرباح»: the same figures on the screen. A wrong custom period says why and shows this month. */
    public function profitPage(Request $request)
    {
        try {
            $period = Period::fromRequest($request);
        } catch (ValidationException $e) {
            [$period, $error] = [Period::of(Period::DEFAULT), $e->validator->errors()->first()];
        }
        $figures = new ProfitFigures($period);

        return view('admin.profit', [
            'tab' => 'more', 'period' => $period, 'f' => $figures, 'report' => ProfitReport::make($figures), 'error' => $error ?? null,
            'fillable' => (int) OrderItem::query()->costable()->sum('qty'), 'hasCosts' => Product::query()->whereNotNull('cost')->exists(),
        ]);
    }

    /** Orders placed before their product had a cost: copy today's onto them. Only empty ones, so a profit already worked out never moves. */
    public function fillCosts(Request $request)
    {
        $pieces = DB::transaction(function () {
            $pieces = (int) OrderItem::query()->costable()->sum('qty');
            // one cost for each product, or for each of its sizes
            foreach (OrderItem::query()->costable()->selectRaw('product_id, size_id, MAX(id) as id')->groupBy('product_id', 'size_id')->pluck('id') as $id) {
                $line = OrderItem::query()->findOrFail($id);
                OrderItem::query()->costable()->where('product_id', $line->product_id)->where('size_id', $line->size_id)->update(['unit_cost' => $line->currentCost()]);
            }

            return $pieces;
        });

        return back()->with('status', $pieces ? 'اتحسبت تكلفة '.Words::pieces($pieces).' من الطلبات القديمة.' : 'مفيش قطع قديمة محتاجة تكلفة.');
    }

    /** @param Closure(Period): Report $make */
    private function download(Request $request, string $page, Closure $make): Response
    {
        try {
            $period = Period::fromRequest($request);
        } catch (ValidationException $e) {
            // a link in a browser, so the message goes to the page the report belongs to
            return $request->expectsJson() ? throw $e : redirect($page)->with('error', $e->validator->errors()->first());
        }

        return Download::from($request, $make($period));
    }

    /** @param list<string> $keys @return array<string, string> */
    private function text(Request $request, array $keys): array
    {
        return collect($keys)->mapWithKeys(fn ($k) => [$k => is_string($v = $request->query($k)) ? mb_substr(trim($v), 0, 120) : ''])->all();
    }
}
