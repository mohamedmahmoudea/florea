<?php

namespace App\Reports;

use App\Models\MonthlyMail;
use App\Reports\Kit\Column;
use App\Reports\Kit\Report;
use App\Reports\Kit\Section;
use App\Services\Monthly\MonthlyReach;
use App\Support\MonthlyCode;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;

/** «تذكير كود الشهر»: for each month the period touches, who was written to and who could not be, and why. As the page «كود الخصم الشهري» counts them. */
final class MonthlyMailsReport
{
    public static function make(Period $period): Report
    {
        $months = self::months($period);
        $sum = array_fill_keys(array_keys(MonthlyReach::STATES), 0);
        foreach ($months as $month) {
            foreach (MonthlyReach::counts($month) as $state => $n) {
                $sum[$state] += $n;
            }
        }

        return new Report('monthly-mails', 'تذكير كود الشهر', $period->label(), [
            ['label' => 'اتبعتت', 'value' => $sum['sent'], 'type' => Column::INT, 'tone' => 'good'],
            ['label' => 'فشلت', 'value' => $sum['failed'], 'type' => Column::INT, 'tone' => $sum['failed'] ? 'bad' : ''],
            ['label' => 'مفيش إيميل', 'value' => $sum['no_email'], 'type' => Column::INT],
            ['label' => 'قفل التذكير', 'value' => $sum['off'], 'type' => Column::INT],
            ['label' => 'استخدم الكود', 'value' => $sum['used'], 'type' => Column::INT],
        ], [
            new Section('تذكير كود الشهر', [
                new Column('month', 'الشهر', Column::CODE, 11),
                new Column('name', 'العميل', width: 22),
                new Column('phone', 'التليفون', Column::CODE, 15),
                new Column('kind', 'الميل', width: 12),
                new Column('state', 'الحالة', width: 20),
                new Column('at', 'اتبعتت يوم', Column::DATE, 13),
                new Column('time', 'الساعة', Column::CODE, 9),
                new Column('to', 'على إيميل', Column::CODE, 26),
                new Column('why', 'السبب', width: 26),
            ], LazyCollection::make(function () use ($months) {
                foreach ($months as $month) {
                    foreach (array_keys(MonthlyMail::KINDS) as $kind) {
                        // everybody is listed once, under the reminder; the other two only where they were really tried
                        $rows = MonthlyReach::query($month, $kind)->when($kind !== 'reminder', fn ($q) => $q->whereIn('state', ['sent', 'failed']))->orderBy('id')->cursor();
                        foreach ($rows as $r) {
                            $sent = $r->state === 'sent' ? Carbon::parse($r->sent_at) : null;
                            yield [
                                'month' => $month,
                                'name' => $r->name,
                                'phone' => $r->phone,
                                'kind' => MonthlyMail::KINDS[$kind],
                                'state' => MonthlyReach::STATES[$r->state][0],
                                'at' => $sent,
                                'time' => $sent?->format('H:i'),
                                'to' => $sent || $r->state === 'failed' ? $r->sent_to : null,
                                'why' => $r->state === 'failed' ? MonthlyReach::reason($r) : null,
                            ];
                        }
                    }
                }
            }), null, self::count($period)),
        ], [], null, ['«اتبعتت» معناها إن سيرفر الميل استلمها. الأرقام اللي فوق للتذكير بس، و«أول الشهر» و«آخر يوم» في الجدول لو اتبعتوا.', 'اللي مفيش عنده إيميل أو قافل التذكير لسه خصمه شغّال عادي.']);
    }

    public static function count(Period $period): int
    {
        return array_sum(array_map(fn (string $m) => array_sum(MonthlyReach::counts($m))
            + MonthlyReach::query($m, 'start')->whereIn('state', ['sent', 'failed'])->count()
            + MonthlyReach::query($m, 'last')->whereIn('state', ['sent', 'failed'])->count(), self::months($period)));
    }

    /** The months of the period in which something happened, or this one while the code is on. @return list<string> */
    private static function months(Period $period): array
    {
        [$from, $to] = [$period->from->format('Y-m'), $period->to->format('Y-m')];
        $on = MonthlyCode::on() !== null;

        return array_values(array_filter(MonthlyReach::months($on), fn (string $m) => $period->isAll() || ($m >= $from && $m <= $to)));
    }
}
