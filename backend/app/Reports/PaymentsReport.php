<?php

namespace App\Reports;

use App\Models\Payment;
use App\Reports\Kit\Column;
use App\Reports\Kit\Report;
use App\Reports\Kit\Section;
use Illuminate\Database\Eloquent\Builder;

/** «المدفوعات»: every payment typed on an order, by the day it was paid. A refund is money out, so it is a minus. */
final class PaymentsReport
{
    public static function make(Period $period): Report
    {
        $query = fn (): Builder => tap(Payment::query(), fn (Builder $q) => $period->applyToDay($q, 'payments.paid_at'));
        $in = "CASE WHEN kind = 'refund' THEN 0 ELSE amount END";
        $out = "CASE WHEN kind = 'refund' THEN amount ELSE 0 END";
        $ways = $query()->selectRaw("method, COUNT(*) as times, SUM({$in}) as paid_in, SUM({$out}) as paid_out")
            ->groupBy('method')->orderByDesc('paid_in')->orderBy('method')->toBase()->get()
            ->map(fn ($w) => ['method' => $w->method, 'times' => (int) $w->times, 'paid_in' => (int) $w->paid_in, 'paid_out' => (int) $w->paid_out, 'net' => (int) $w->paid_in - (int) $w->paid_out]);
        $net = $ways->sum('net');
        $kinds = $query()->selectRaw('kind, SUM(amount) as total')->groupBy('kind')->toBase()->pluck('total', 'kind');

        return new Report('payments', 'المدفوعات', $period->label(), [
            ['label' => 'دخل في الفترة', 'value' => $ways->sum('paid_in'), 'type' => Column::MONEY, 'tone' => 'good'],
            ['label' => Payment::KINDS['deposit'], 'value' => (int) ($kinds['deposit'] ?? 0), 'type' => Column::MONEY],
            ['label' => Payment::KINDS['balance'], 'value' => (int) ($kinds['balance'] ?? 0), 'type' => Column::MONEY],
            ['label' => 'رجع للعملاء', 'value' => $ways->sum('paid_out'), 'type' => Column::MONEY],
            ['label' => 'الصافي', 'value' => $net, 'type' => Column::MONEY, 'tone' => $net < 0 ? 'bad' : 'good'],
            ['label' => 'عدد الدفعات', 'value' => $ways->sum('times'), 'type' => Column::INT],
        ], [
            new Section('المدفوعات', [
                new Column('date', 'التاريخ', Column::DATE, 13),
                new Column('code', 'الطلب', Column::CODE, 12),
                new Column('name', 'العميل', width: 24),
                new Column('kind', 'النوع', width: 14),
                new Column('method', 'الطريقة', width: 18),
                new Column('amount', 'المبلغ', Column::MONEY, 13, total: true),
                new Column('status', 'حالة الطلب', width: 15),
                new Column('note', 'ملاحظة', width: 34, pdf: false),
                new Column('by', 'سجّلها', width: 18, pdf: false),
            ], $query()->with(['order:id,code,customer_name,status', 'user:id,name'])->orderBy('payments.paid_at')->orderBy('payments.id')->lazy(500)->map(fn (Payment $p) => [
                'date' => $p->paid_at,
                'code' => $p->order?->code,
                'name' => $p->order?->customer_name,
                'kind' => Payment::KINDS[$p->kind] ?? $p->kind,
                'method' => $p->method,
                'amount' => $p->kind === 'refund' ? -$p->amount : $p->amount,
                'status' => $p->order?->status->label(),
                'note' => $p->note,
                'by' => $p->user?->name,
            ]), null, $ways->sum('times'), ['amount' => $net]),
            new Section('حسب الطريقة', [
                new Column('method', 'الطريقة', width: 26),
                new Column('times', 'عدد الدفعات', Column::INT, 15, total: true),
                new Column('paid_in', 'اتدفع', Column::MONEY, 16, total: true),
                new Column('paid_out', 'رجع للعملاء', Column::MONEY, 16, total: true),
                new Column('net', 'الصافي', Column::MONEY, 16, total: true),
            ], $ways->all()),
        ], [], null, ['الفترة هنا بيوم الدفع، مش بيوم الطلب. والطلب الملغي أو المرتجع اللي اتدفع عليه حاجة داخل لحد ما تسجّل إنها رجعت.']);
    }
}
