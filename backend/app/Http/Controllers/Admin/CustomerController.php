<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Services\CustomerTokens;
use App\Support\CustomerSearch;
use App\Support\OrderFilters;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    /**
     * Customers are orders grouped by phone. Store accounts (App\Models\Customer) are marked on the same rows, and
     * ?accounts=1 lists the accounts themselves (some have not ordered yet).
     */
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if ($request->boolean('accounts')) {
            return $this->accounts($q);
        }

        $groups = Order::query()
            ->selectRaw('phone, COUNT(*) as orders_count, MAX(id) as last_id')
            ->when($q !== '', function ($query) use ($q) {
                $match = Order::query()->select('phone');
                OrderFilters::search($match, $q);
                $query->whereIn('phone', $match);
            })
            ->groupBy('phone')
            ->orderByDesc('last_id')
            ->paginate(30)->withQueryString();

        $phones = $groups->getCollection()->pluck('phone')->all();
        $latest = Order::query()->whereIn('id', $groups->getCollection()->pluck('last_id'))->get()->keyBy('phone');
        $paid = Payment::query()
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->whereIn('orders.phone', $phones)
            ->selectRaw("orders.phone as phone, SUM(CASE WHEN payments.kind = 'refund' THEN -payments.amount ELSE payments.amount END) as paid")
            ->groupBy('orders.phone')->pluck('paid', 'phone');
        $withAccount = Customer::query()->whereIn('phone', $phones)->pluck('phone')->flip();

        $groups->getCollection()->transform(fn ($g) => (object) [
            'phone' => $g->phone,
            'name' => $latest[$g->phone]->customer_name ?? $g->phone,
            'orders_count' => (int) $g->orders_count,
            'paid' => (int) ($paid[$g->phone] ?? 0),
            'last_at' => $latest[$g->phone]->created_at ?? null,
            'account' => isset($withAccount[$g->phone]),
        ]);

        return view('admin.customers.index', ['tab' => 'more', 'customers' => $groups, 'q' => $q, 'accountsCount' => Customer::count()]);
    }

    private function accounts(string $q)
    {
        $accounts = tap(Customer::query()->withCount('orders'), fn ($query) => CustomerSearch::accounts($query, $q))
            ->orderByDesc('id')->paginate(30)->withQueryString();

        return view('admin.customers.accounts', ['tab' => 'more', 'accounts' => $accounts, 'q' => $q]);
    }

    public function show(string $phone)
    {
        $orders = Order::query()->withMoney()->where('orders.phone', $phone)
            ->orderByDesc('orders.id')->get();
        $account = Customer::query()->withCount('orders')->where('phone', $phone)->first();
        abort_if($orders->isEmpty() && $account === null, 404);

        return view('admin.customers.show', [
            'tab' => 'more',
            'phone' => $phone,
            'name' => $orders->first()->customer_name ?? $account->name,
            'orders' => $orders,
            'paid' => (int) $orders->sum('paid'),
            'account' => $account,
        ]);
    }

    /**
     * Few accounts have an email (it is only for the reminder of the month's code) and the shop sends no SMS, so a forgotten password is reset here: a new temporary password is shown once to the
     * admin, who sends it to the customer on WhatsApp. Every device signed in to the account is signed out.
     */
    public function resetPassword(string $phone, CustomerTokens $tokens)
    {
        $account = Customer::where('phone', $phone)->firstOrFail();
        $temp = self::temporaryPassword();
        $account->update(['password' => $temp]);
        $tokens->revokeAll($account);

        return redirect('/admin/customers/'.$phone)->with('temp_password', $temp);
    }

    /** 10 characters that are easy to read aloud and type on a phone: no 0/O, 1/l/I. */
    private static function temporaryPassword(): string
    {
        $letters = 'abcdefghjkmnpqrstuvwxyz';
        $digits = '23456789';
        $out = '';
        for ($i = 0; $i < 5; $i++) {
            $out .= $letters[random_int(0, strlen($letters) - 1)];
        }
        for ($i = 0; $i < 5; $i++) {
            $out .= $digits[random_int(0, strlen($digits) - 1)];
        }

        return $out;
    }
}
