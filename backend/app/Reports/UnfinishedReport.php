<?php

namespace App\Reports;

use App\Models\UnfinishedForm;
use App\Reports\Kit\Column;
use App\Reports\Kit\Report;
use App\Reports\Kit\Section;
use Illuminate\Database\Eloquent\Builder;

/** «ما كمّلوش», as the page lists them now: the ones who ordered or made an account are gone from it. */
final class UnfinishedReport
{
    /**
     * @param  Builder<UnfinishedForm>  $forms  visible(), with the page's filters
     * @param  list<array{0: string, 1: string}>  $filters
     */
    public static function make(Builder $forms, array $filters = []): Report
    {
        $rows = $forms->latest('typed_at')->latest('id')->get();
        $waiting = $rows->whereNull('contacted_at')->count();

        return new Report('unfinished', 'ما كمّلوش', 'آخر '.UnfinishedForm::KEEP_DAYS.' يوم', [
            ['label' => 'ما كمّلوش', 'value' => $rows->count(), 'type' => Column::INT],
            ['label' => 'لسه', 'value' => $waiting, 'type' => Column::INT, 'hint' => 'محدش كلمهم'],
            ['label' => 'اتكلمنا معاهم', 'value' => $rows->count() - $waiting, 'type' => Column::INT],
        ], [
            new Section('ما كمّلوش', [
                new Column('date', 'التاريخ', Column::DATE, 13),
                new Column('name', 'الاسم', width: 20),
                new Column('phone', 'التليفون', Column::CODE, 15),
                new Column('email', 'الإيميل', Column::CODE, 26),
                new Column('governorate', 'المحافظة', width: 14),
                new Column('stage', 'وقف عند', width: 14),
                new Column('items', 'اللي في الشنطة', width: 36),
                new Column('state', 'الحالة', width: 14),
            ], $rows->map(fn (UnfinishedForm $f) => [
                'date' => $f->typed_at,
                'name' => $f->name,
                'phone' => $f->phone,
                'email' => $f->email,
                'governorate' => $f->governorate,
                'stage' => $f->stageLabel(),
                'items' => collect($f->items ?? [])->map(fn (array $i) => $i['name'].(($i['colors'] ?? null) ? ' ('.$i['colors'].')' : '').' × '.$i['qty'])->implode('، ') ?: null,
                'state' => $f->contacted_at ? 'اتكلمنا معاه' : 'لسه',
            ])),
        ], $filters, null, [
            'اللي كتب رقمه أو إيميله في الطلب أو الحساب الجديد وما كمّلش من '.UnfinishedForm::QUIET_MINUTES.' دقيقة أو أكتر. أول ما يطلب أو يعمل حساب بيتشال من هنا، وبعد '.UnfinishedForm::KEEP_DAYS.' يوم بياناته بتتمسح.',
        ]);
    }
}
