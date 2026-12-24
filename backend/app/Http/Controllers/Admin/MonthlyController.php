<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\Responds;
use App\Http\Controllers\Controller;
use App\Mail\ShopMails;
use App\Models\MonthlyMail;
use App\Models\Setting;
use App\Services\Monthly\MonthlyMailer;
use App\Services\Monthly\MonthlyOffer;
use App\Services\Monthly\MonthlyReach;
use App\Support\MonthlyCode;
use Illuminate\Http\Request;

/** «المزيد ← كود الخصم الشهري» (docs/MONTHLY-CODE.md): the switch, the value, the months ahead, the window, the emails, who got them and who used it. */
class MonthlyController extends Controller
{
    use Responds;

    private const PER_PAGE = 20;

    public function edit(Request $request)
    {
        $setting = Setting::current();
        $s = MonthlyCode::normalize($setting->monthly);
        $months = MonthlyReach::months();
        $month = in_array($request->query('month'), $months, true) ? $request->query('month') : MonthlyCode::month();
        $kinds = MonthlyMailer::kinds($setting, $month);
        $kind = in_array($request->query('kind'), $kinds, true) ? $request->query('kind') : 'reminder';
        $state = is_string($request->query('state')) && isset(MonthlyReach::STATES[$request->query('state')]) ? $request->query('state') : '';
        $uses = MonthlyOffer::uses($month);

        return view('admin.monthly', [
            'tab' => 'more', 's' => $s, 'now' => MonthlyCode::term($s), 'ahead' => array_map(fn ($m) => MonthlyCode::term($s, $m), MonthlyCode::ahead()),
            'months' => $months, 'month' => $month, 'kinds' => $kinds, 'kind' => $kind, 'state' => $state,
            'ready' => ShopMails::isReady(),
            'counts' => MonthlyReach::counts($month, $kind),
            'people' => MonthlyReach::query($month, $kind, $state ?: null)->orderByRaw("CASE state WHEN 'failed' THEN 0 WHEN 'sent' THEN 1 WHEN 'waiting' THEN 2 ELSE 3 END")
                ->orderByDesc('id')->paginate(self::PER_PAGE, pageName: 'who')->withQueryString()->fragment('who'),
            'uses' => (clone $uses)->orderByDesc('id')->paginate(self::PER_PAGE, pageName: 'used')->withQueryString()->fragment('used'),
            'figures' => ['entitled' => MonthlyReach::entitled($month), 'used' => (clone $uses)->distinct()->count('customer_id'), 'saved' => (int) (clone $uses)->sum('monthly_discount')],
        ]);
    }

    public function update(Request $request)
    {
        $money = ['nullable', 'integer', 'min:0', 'max:'.MonthlyCode::MAX_AMOUNT];
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:'.MonthlyCode::MAX_AMOUNT],
            'min_subtotal' => $money,
            'months' => ['nullable', 'array'],
            'months.*.code' => ['nullable', 'string', fn ($attr, $v, $fail) => MonthlyCode::code($v) === null ? $fail('الاسم حروف إنجليزي أو أرقام أو شرطة، من 3 لـ 20.') : null],
            'months.*.amount' => ['nullable', 'integer', 'min:1', 'max:'.MonthlyCode::MAX_AMOUNT],
            'months.*.min_subtotal' => $money,
            'popup.repeat_days' => ['required', 'integer', 'between:1,30'],
            'mail.days' => ['required', 'integer', 'between:1,20'],
            'mail.hour' => ['required', 'integer', 'between:8,21'],
        ], [
            'amount.*' => 'اكتب قيمة الخصم بالجنيه، رقم صحيح من 1.', 'min_subtotal.*' => 'اكتب الحد الأدنى رقم صحيح، أو سيبه فاضي.',
            'months.*.amount.*' => 'اكتب القيمة رقم صحيح من 1، أو سيبها فاضية.', 'months.*.min_subtotal.*' => 'اكتب الحد الأدنى رقم صحيح، أو سيبه فاضي.',
            'popup.repeat_days.*' => 'من يوم لـ 30 يوم.', 'mail.days.*' => 'من يوم لـ 20 يوم.', 'mail.hour.*' => 'اختار ساعة من 8 الصبح لـ 9 بالليل.',
        ]);

        $flag = fn (string $key) => $request->boolean($key);
        $s = MonthlyCode::normalize([
            'enabled' => $flag('enabled'), 'amount' => $data['amount'], 'min_subtotal' => $data['min_subtotal'] ?? null,
            'months' => array_intersect_key($request->input('months') ?: [], array_flip(MonthlyCode::ahead())), // months that are over keep nothing of their own
            'popup' => ['on' => $flag('popup.on'), 'repeat_days' => $data['popup']['repeat_days'], 'members' => $flag('popup.members'), 'mobile' => $flag('popup.mobile'), 'desktop' => $flag('popup.desktop')],
            'mail' => ['reminder' => $flag('mail.reminder'), 'days' => $data['mail']['days'], 'hour' => $data['mail']['hour'], 'start' => $flag('mail.start'), 'last' => $flag('mail.last')],
        ]);
        Setting::current()->update(['monthly' => $s]);

        return $this->done($request, $s['enabled'] ? 'اتحفظ، والكود شغّال في المتجر خلال دقيقة' : 'اتحفظ، والكود مقفول: المتجر زي ما هو من غيره', url('/admin/monthly'));
    }

    /** «ابعت تاني» */
    public function again(Request $request, int $mail, MonthlyMailer $mailer)
    {
        $row = MonthlyMail::query()->with('customer')->find($mail);
        $why = $row === null ? 'الميل ده مبقاش موجود.' : $mailer->again($row);
        if ($why !== null) {
            return $request->expectsJson() ? response()->json(['message' => $why], 409) : back()->with('error', $why);
        }
        $to = (string) $request->headers->get('referer');

        return $this->done($request, 'اتبعتت لـ '.$row->customer->name.'.', str_starts_with($to, url('/admin/monthly')) ? $to : url('/admin/monthly#who'));
    }
}
