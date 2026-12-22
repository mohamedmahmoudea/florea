<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\Responds;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OrderItemRequest;
use App\Models\Order;
use App\Services\OrderItemEditor;
use App\Support\Fmt;
use Illuminate\Http\Request;

/** Which pieces are in an order. The price, quantity and colours of one are OrderController::updateItem. */
class OrderItemController extends Controller
{
    use Responds;

    public function __construct(private OrderItemEditor $editor) {}

    public function store(OrderItemRequest $request, Order $order)
    {
        return $this->told($request, 'اتضاف للطلب', $this->editor->add($order, $request->validated(), $request->user()));
    }

    public function replace(OrderItemRequest $request, Order $order, int $item)
    {
        return $this->told($request, 'اتبدّل المنتج', $this->editor->replace($order, $item, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, Order $order, int $item)
    {
        $data = $request->validate(['seen' => ['required', 'string', 'size:40']], ['seen.*' => 'حدّث الصفحة وجرّب تاني.']);

        return $this->told($request, 'اتشال من الطلب', $this->editor->remove($order, $item, $data['seen'], $request->user()));
    }

    /** What was done, and the money as it is now. */
    private function told(Request $request, string $did, Order $order)
    {
        $money = match (true) {
            $order->price_pending => 'الإجمالي لسه هيتحدد',
            $order->overpaid() > 0 => 'المدفوع أكتر من الإجمالي بـ '.Fmt::money($order->overpaid()),
            default => 'الباقي على العميل '.Fmt::money($order->balance()),
        };

        return $this->done($request, $did.'. '.$money, url('/admin/orders/'.$order->id));
    }
}
