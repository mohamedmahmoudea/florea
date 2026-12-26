<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Http\Controllers\Admin\Concerns\Responds;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreOrderRequest;
use App\Http\Requests\Admin\UpdateOrderRequest;
use App\Models\MailLog;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Setting;
use App\Reports\Kit\Brand;
use App\Reports\OrderInvoice;
use App\Services\OrderItemEditor;
use App\Services\OrderPlacer;
use App\Services\OrderRepricer;
use App\Services\SizeStock;
use App\Support\Fmt;
use App\Support\OrderFilters;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    use Responds;

    public function index(Request $request)
    {
        $f = [
            'q' => trim((string) $request->query('q', '')),
            'status' => OrderStatus::tryFrom((string) $request->query('status', ''))?->value ?? '',
            'source' => OrderSource::tryFrom((string) $request->query('source', ''))?->value ?? '',
            'sort' => $request->query('sort') === 'new' ? 'new' : 'due',
            'due' => in_array($request->query('due'), array_keys(OrderFilters::DUE), true) ? $request->query('due') : '',
            'price' => $request->query('price') === 'pending' ? 'pending' : '',
            'created' => in_array($request->query('created'), ['today', 'month'], true) ? $request->query('created') : '',
        ];

        $query = Order::query()->withMoney();
        OrderFilters::apply($query, $f);
        $f['sort'] === 'new'
            ? $query->orderByDesc('orders.created_at')->orderByDesc('orders.id')
            : $query->orderBy('orders.due_date')->orderBy('orders.id');

        $orders = $query->paginate(30)->withQueryString();

        return view('admin.orders.index', [
            'tab' => 'orders',
            'orders' => $orders,
            'f' => $f,
            'hasAny' => Order::query()->exists(),
        ]);
    }

    public function show(Order $order)
    {
        $order = Order::query()->withMoney()->with(['items', 'payments' => fn ($q) => $q->orderBy('paid_at')->orderBy('id'), 'events.user'])->findOrFail($order->id);
        $first = trim(explode(' ', trim($order->customer_name))[0] ?? '');
        $wa = null;
        if (preg_match('/^01[0125]\d{8}$/', $order->phone)) {
            $text = 'أهلاً '.$first.'، بخصوص طلبك '.$order->code.' من فلوريا: حالته دلوقتي «'.$order->status->forCustomer()->label().'».';
            $wa = 'https://wa.me/'.Phone::whatsapp($order->phone).'?text='.rawurlencode($text);
        }

        return view('admin.orders.show', [
            'tab' => 'orders',
            'order' => $order,
            'wa' => $wa,
            'editRefusal' => OrderItemEditor::refusal($order),
            'seen' => OrderItemEditor::stamp($order),
            'products' => Product::query()->orderBy('sort')->orderBy('id')->with('sizes')->get(['id', 'name_ar', 'name_en', 'price', 'old_price', 'discount_percent', 'lead_days', 'visible', 'sizes_on', 'custom_size']),
            'mails' => MailLog::query()->where('order_id', $order->id)->where('key', '!=', 'admin_new_order')->orderBy('id')->get(),
            'events' => $order->events->sortByDesc(fn ($e) => $e->at->timestamp * 1000000 + $e->id)->values(),
        ]);
    }

    /** «طباعة الفاتورة»: the PDF invoice's own figures as a page the phone prints itself. */
    public function printInvoice(int $order)
    {
        $order = Order::query()->withMoney()->with('items')->findOrFail($order);

        return view('admin.orders.invoice-print', OrderInvoice::data($order) + ['order' => $order, 'brand' => Brand::current()]);
    }

    public function create()
    {
        $settings = Setting::current();

        return view('admin.orders.create', [
            'tab' => 'orders',
            'products' => Product::query()->orderBy('sort')->orderBy('id')->with('sizes')->get(['id', 'name_ar', 'price', 'old_price', 'discount_percent', 'lead_days', 'sizes_on', 'custom_size']),
            'governorates' => $settings->governorates ?? [],
            'depositPercent' => (int) $settings->deposit_percent,
        ]);
    }

    public function store(StoreOrderRequest $request, OrderPlacer $placer)
    {
        $data = $request->validated();
        $source = OrderSource::from($data['source']);
        $due = $data['due_date'] ?? null;

        $order = DB::transaction(function () use ($placer, $data, $source, $request, $due) {
            $order = $placer->place([
                'customer' => $data['customer'],
                'items' => $data['items'],
                'shipping_fee' => (int) ($data['shipping_fee'] ?? 0),
                'discount' => (int) ($data['discount'] ?? 0),
            ], $source, $request->user());
            if ($due !== null) {
                // An explicit due date overrides the computed one (rush stays as computed).
                $order->update(['due_date' => $due]);
            }

            return $order;
        });

        return $this->done($request, 'اتسجّل الطلب '.$order->code, url('/admin/orders/'.$order->id));
    }

    public function update(UpdateOrderRequest $request, Order $order, OrderRepricer $repricer)
    {
        $data = $request->validated();
        if (isset($data['phone'])) {
            $data['phone'] = Phone::normalize($data['phone']);
        }
        if (array_key_exists('rush', $data)) {
            $data['rush'] = (bool) $data['rush'];
        }

        DB::transaction(function () use ($order, $data, $repricer) {
            $order->update($data);
            $repricer->sync($order); // rolls the update back if the discount now exceeds the total
        });

        return $this->done($request, 'اتحفظ الطلب', url('/admin/orders/'.$order->id));
    }

    public function updateItem(Request $request, Order $order, int $item, OrderRepricer $repricer, SizeStock $stock)
    {
        $item = OrderItem::query()->find($item) ?? throw ValidationException::withMessages(['item' => 'المنتج ده اتشال من الطلب. حدّث الصفحة.']);
        abort_unless($item->order_id === $order->id, 404);
        $request->merge(array_map(Fmt::latin(...), $request->only(['unit_price', 'unit_cost', 'qty'])));
        $data = $request->validate([
            'unit_price' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000'],
            'unit_cost' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000'],
            'qty' => ['sometimes', 'required', 'integer', 'min:1', 'max:20'],
            'colors' => ['sometimes', 'nullable', 'string', 'max:255'],
            'seen' => ['sometimes', 'string', 'size:40'],
        ], ['seen.*' => 'حدّث الصفحة وجرّب تاني.', 'colors.max' => 'الألوان طويلة قوي، اختصرها.', '*.integer' => 'اكتب رقم صحيح (من غير كسور).', '*.min' => 'الرقم مايكونش بالسالب.', 'qty.max' => 'الكمية لحد ٢٠ بس.']);

        $seen = $data['seen'] ?? null;
        unset($data['seen']);

        // The form always sends the field, so only a real change is written: saving a price keeps the customer's own choice.
        $notes = [];
        $name = 'بند «'.Str::limit($item->fullName(), 40).'»';
        if (array_key_exists('colors', $data)) {
            $new = trim((string) $data['colors']);
            $old = $item->colorsLine();
            unset($data['colors']);
            if ($new !== $old) {
                $data['colors'] = $new === '' ? null : $new;
                if (! empty($item->spec['colors'])) {
                    $data['spec'] = ['colors' => []] + $item->spec;
                }
                $notes[] = Str::limit('اتغيّرت ألوان «'.Str::limit($item->fullName(), 40).'» من «'.($old ?: 'مفيش').'» لـ «'.($new ?: 'مفيش').'»', 252);
            }
        }

        $money = fn (?int $n) => $n === null ? 'لسه هيتحدد' : Fmt::money($n);

        DB::transaction(function () use ($item, $order, $data, $repricer, $stock, $notes, $name, $money, $request, $seen) {
            $old = (int) Order::query()->withMoney()->lockForUpdate()->findOrFail($order->id)->items_total;
            $now = $order->items()->lockForUpdate()->find($item->id);
            if (! $now || ($seen !== null && ! hash_equals(OrderItemEditor::itemStamp($now), $seen))) {
                throw ValidationException::withMessages(['item' => 'المنتج ده اتغيّر بعد ما فتحت الصفحة دي. حدّث الصفحة وشوف الأرقام الجديدة الأول.']);
            }
            $was = $item->refresh()->only(['unit_price', 'qty']);
            $item->update($data);
            $stock->resize($item); // refuses more than its size has left
            $repricer->sync($order, $old);
            if ($was['unit_price'] !== $item->unit_price) {
                $notes[] = $name.': السعر بقى '.$money($item->unit_price).' بدل '.$money($was['unit_price']);
            }
            if ($was['qty'] !== $item->qty) {
                $notes[] = $name.': الكمية بقت '.Fmt::num($item->qty).' بدل '.Fmt::num($was['qty']);
            }
            foreach ($notes as $note) {
                OrderEvent::create([
                    'order_id' => $order->id, 'status' => $order->status->value,
                    'at' => now(), 'note' => $note, 'user_id' => $request->user()->id,
                ]);
            }
        });

        return $this->done($request, 'اتحفظ البند', url('/admin/orders/'.$order->id));
    }
}
