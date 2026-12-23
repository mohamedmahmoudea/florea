<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\UnfinishedForm;
use App\Services\Attention;
use App\Support\Notices;

class BadgeController extends Controller
{
    public function __invoke()
    {
        // `new` is on «الطلبات», `urgent` (the red lines of «محتاج منك») on «النهارده», `unfinished` on «ما كمّلوش», `notices` on the bell
        return response()->json([
            'new' => Order::query()->where('status', OrderStatus::New->value)->count(),
            'urgent' => Attention::urgent(),
            'unfinished' => UnfinishedForm::query()->visible()->waiting()->count(),
            'notices' => Notices::count(),
        ])->header('Cache-Control', 'no-store');
    }
}
