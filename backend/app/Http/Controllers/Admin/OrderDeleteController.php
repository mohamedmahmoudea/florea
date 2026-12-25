<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\Responds;
use App\Http\Controllers\Controller;
use App\Models\DeletedOrder;
use App\Models\Order;
use App\Services\OrderRemover;
use Illuminate\Http\Request;

/** «حذف الطلب» and what is left of the deleted ones. */
class OrderDeleteController extends Controller
{
    use Responds;

    public function index()
    {
        return view('admin.orders.deleted', ['tab' => 'orders', 'orders' => DeletedOrder::query()->with('user')->latest('id')->paginate(30)]);
    }

    public function destroy(Request $request, Order $order, OrderRemover $remover)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
        $line = $remover->remove($order, $request->user(), $data['reason'] ?? null);

        return $this->done($request, 'اتحذف الطلب '.$line->code, url('/admin/orders'));
    }
}
