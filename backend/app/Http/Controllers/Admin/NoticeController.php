<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StaffNotice;
use App\Support\Notices;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/** The bell in the top bar. Its count comes with /admin/badge; the list is asked for when it is opened. */
class NoticeController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['count' => Notices::count(), 'items' => Notices::latest()])->header('Cache-Control', 'no-store');
    }

    /** Opens what it is about, and it is read. The list on the screen can be a minute old, so it can be gone by now. */
    public function open(int $notice): RedirectResponse
    {
        $notice = StaffNotice::query()->find($notice);
        if ($notice === null) {
            return back(fallback: url('/admin'))->with('error', 'الإشعار ده مبقاش موجود، غالبًا اتعمل اللازم فيه.');
        }
        Notices::read($notice);

        return redirect($notice->path);
    }

    public function read(): JsonResponse
    {
        Notices::read();

        return $this->index();
    }
}
