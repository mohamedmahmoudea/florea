<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Services\Monthly\MonthlyMailer;
use Illuminate\Http\Request;

/** «وقّف التذكير» from an email. Opening the link changes nothing (mail programs open links by themselves); the button does, and so does the mail program's own. */
class ReminderController extends Controller
{
    public function show(Request $request, int $customer)
    {
        return $this->page($this->find($request, $customer) === null ? 'done' : 'ask');
    }

    public function stop(Request $request, int $customer)
    {
        $this->find($request, $customer)?->update(['reminder_off_at' => now()]);

        return $this->page('done');
    }

    /** Null when the account is gone, has another address now or stopped them already: there is nothing left to stop. */
    private function find(Request $request, int $id): ?Customer
    {
        abort_unless($request->hasValidSignature(false), 404);
        $customer = Customer::query()->whereNull('reminder_off_at')->find($id);

        return $customer !== null && hash_equals(MonthlyMailer::address((string) $customer->email), (string) $request->query('to')) ? $customer : null;
    }

    private function page(string $state)
    {
        return response()->view('store.reminder', ['state' => $state])->header('Cache-Control', 'private, no-store');
    }
}
