<?php

namespace App\Reports;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Reports\Kit\Column;
use App\Reports\Kit\Report;
use App\Reports\Kit\Section;
use App\Support\CustomerSearch;
use App\Support\OrderFilters;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * «تقرير العملاء». A customer is a phone number, as on the customers page: whoever ordered in the period (cancelled and returned orders do not
 * count). With `accounts` it is the store accounts instead, all of them, with what each bought in the period.
 */
final class CustomersReport
{
    /** @param array<string, string> $filters q, accounts */
    public static function make(Period $period, array $filters): Report
    {
        $accounts = ($filters['accounts'] ?? '') === '1';
        $rows = self::query($period, trim($filters['q'] ?? ''), $accounts)->get(); // once: paging would add it all up again for each page
        [$from, $to] = [$period->from->startOfDay(), $period->to->endOfDay()];

        $sums = ['customers' => 0, 'new' => 0, 'repeat' => 0, 'sales' => 0];
        foreach ($rows as $r) {
            $sums['customers']++;
            $start = $accounts ? $r->joined_at : $r->first_at;
            $sums['new'] += $start !== null && Carbon::parse($start)->betweenIncluded($from, $to) ? 1 : 0;
            $sums['repeat'] += $r->ever_count >= 2 ? 1 : 0;
            $sums['sales'] += (int) $r->total;
        }

        return new Report('customers', $accounts ? 'تقرير حسابات الموقع' : 'تقرير العملاء', $period->label(), [
            ['label' => $accounts ? 'الحسابات' : 'العملاء', 'value' => $sums['customers'], 'type' => Column::INT, 'hint' => $accounts ? 'كل اللي عملوا حساب على الموقع' : 'طلبوا في الفترة دي'],
            ['label' => 'جديد في الفترة', 'value' => $sums['new'], 'type' => Column::INT, 'hint' => $accounts ? 'عملوا الحساب في الفترة' : 'أول طلب ليهم كان فيها'],
            ['label' => 'طلبوا أكتر من مرة', 'value' => $sums['repeat'], 'type' => Column::INT, 'hint' => 'من أول ما المحل اشتغل'],
            ['label' => 'المبيعات', 'value' => $sums['sales'], 'type' => Column::MONEY, 'tone' => 'good', 'hint' => 'في الفترة دي'],
        ], [
            new Section($accounts ? 'الحسابات' : 'العملاء', [
                new Column('name', 'الاسم', width: 24),
                new Column('phone', 'التليفون', Column::CODE, 16),
                new Column('governorate', 'المحافظة', width: 15),
                new Column('orders', 'طلبات', Column::INT, 10, total: true),
                new Column('total', 'اشترى بـ', Column::MONEY, 14, total: true),
                new Column('last_at', 'آخر طلب', Column::DATE, 14),
                new Column('account', 'حساب', width: 10),
                new Column('email', 'الإيميل', Column::CODE, 30, pdf: false),
                new Column('first_at', 'أول طلب', Column::DATE, 14, pdf: false),
            ], $rows->map(fn ($r) => [
                'name' => $r->name,
                'phone' => $r->phone,
                'governorate' => $r->governorate,
                'orders' => (int) $r->orders,
                'total' => (int) $r->total,
                'last_at' => $r->last_at ? Carbon::parse($r->last_at) : null,
                'account' => $r->joined_at ? 'عنده' : null,
                'email' => $r->email,
                'first_at' => $r->first_at ? Carbon::parse($r->first_at) : null,
            ]), 'الأكتر شراءً الأول. «آخر طلب» من كل طلباته، و«طلبات» و«اشترى بـ» في الفترة بس.'),
        ], trim($filters['q'] ?? '') !== '' ? [['بحث', '«'.trim($filters['q']).'»']] : [], null, [
            'العميل هو رقم التليفون: كل الطلبات اللي بنفس الرقم عميل واحد، والاسم من آخر طلب.',
            'الطلب الملغي أو المرتجع مش محسوب خالص، واللي سعره لسه ماتحددش محسوب في عدد الطلبات بس.',
        ]);
    }

    /** One row per customer: the period's orders and money, and from all the orders ever the first, the last and how many. */
    private static function query(Period $period, string $q, bool $accounts): Builder
    {
        $alive = fn () => Order::query()->whereNotIn('orders.status', OrderStatus::DEAD);

        $money = $alive()->withMoney();
        $period->apply($money);
        $inPeriod = DB::query()->fromSub($money, 'o')->groupBy('o.phone')
            ->selectRaw('o.phone as phone, COUNT(*) as orders, SUM(CASE WHEN o.price_pending THEN 0 ELSE o.items_total + o.shipping_fee - o.discount - o.family_discount - o.monthly_discount END) as total');
        $ever = $alive()->groupBy('phone')->selectRaw('phone, COUNT(*) as ever_count, MAX(id) as last_id, MIN(created_at) as first_at')->toBase();

        $query = $accounts
            ? DB::table('customers as c')->leftJoinSub($inPeriod, 'p', 'p.phone', '=', 'c.phone')
            : DB::query()->fromSub($inPeriod, 'p')->leftJoin('customers as c', 'c.phone', '=', 'p.phone');
        $phone = $accounts ? 'c.phone' : 'p.phone';

        $query->leftJoinSub($ever, 'e', 'e.phone', '=', $phone)
            ->leftJoin('orders as l', fn (JoinClause $j) => $j->on('l.id', '=', 'e.last_id'))
            ->select([$phone, 'l.governorate', 'l.created_at as last_at', 'e.first_at', 'c.created_at as joined_at'])
            ->selectRaw('COALESCE(l.customer_name, c.name) as name, COALESCE(p.orders, 0) as orders, COALESCE(p.total, 0) as total, COALESCE(e.ever_count, 0) as ever_count')
            ->selectSub(Order::query()->select('email')->whereColumn('orders.phone', $phone)->whereNotNull('email')->orderByDesc('id')->limit(1)->toBase(), 'email')
            ->orderByDesc('total')->orderByDesc('orders')->orderBy($phone);

        if ($q !== '') {
            $accounts
                ? $query->whereIn('c.id', tap(Customer::query()->select('id'), fn ($w) => CustomerSearch::accounts($w, $q)))
                : $query->whereIn('p.phone', tap(Order::query()->select('phone'), fn ($w) => OrderFilters::search($w, $q)));
        }

        return $query;
    }
}
