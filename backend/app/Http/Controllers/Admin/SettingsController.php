<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\Responds;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    use Responds;

    public function edit()
    {
        return view('admin.settings', ['tab' => 'more', 's' => Setting::current(), 'feed' => rtrim((string) config('florea.store_url'), '/').'/feeds/products.xml']);
    }

    public function update(Request $request)
    {
        $validator = Validator::make(['pixel_id' => trim((string) $request->input('pixel_id')) ?: null, 'ga4_id' => strtoupper(trim((string) $request->input('ga4_id'))) ?: null] + $request->all(), [
            'whatsapp' => ['required', 'regex:/^\d{10,15}$/'],
            'instagram' => ['nullable', 'regex:/^@?[A-Za-z0-9._]{0,30}$/'],
            'deposit_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'governorates' => ['required', 'string', 'max:4000'],
            'price_display' => ['sometimes', Rule::in(['from', 'range'])],
            'promo_ar' => ['nullable', 'string', 'max:200'],
            'promo_en' => ['nullable', 'string', 'max:200'],
            'pixel_id' => ['nullable', 'regex:/^\d{10,20}$/'],
            'ga4_id' => ['nullable', 'regex:/^G-[A-Z0-9]{4,20}$/'],
        ], [
            'whatsapp.regex' => 'رقم الواتساب أرقام بس (من 10 لـ 15 رقم) من غير + ولا مسافات.',
            'instagram.regex' => 'اسم الحساب حروف إنجليزي وأرقام ونقطة وشرطة سفلية بس.',
            'pixel_id.regex' => 'رقم البيكسل أرقام بس، من 10 لـ 20 رقم.',
            'ga4_id.regex' => 'الكود بيبدأ بـ G- وبعده حروف إنجليزي وأرقام.',
            'governorates.required' => 'اكتب محافظة واحدة على الأقل.',
        ]);

        $govs = [];
        $validator->after(function ($v) use ($request, &$govs) {
            $govs = array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $request->input('governorates'))), fn ($g) => $g !== ''));
            if ($govs === []) {
                $v->errors()->add('governorates', 'اكتب محافظة واحدة على الأقل.');
            } elseif (count($govs) !== count(array_unique($govs))) {
                $v->errors()->add('governorates', 'فيه محافظة مكررة. شيل التكرار.');
            } elseif (count($govs) > 40 || max(array_map('mb_strlen', $govs)) > 60) {
                $v->errors()->add('governorates', 'القايمة طويلة أو فيه اسم أطول من 60 حرف.');
            }
        });
        $data = $validator->validate();

        Setting::current()->update([
            'whatsapp' => $data['whatsapp'],
            'instagram' => ltrim((string) ($data['instagram'] ?? ''), '@'),
            'deposit_percent' => (int) $data['deposit_percent'],
            'governorates' => $govs,
            'promo_ar' => (string) ($data['promo_ar'] ?? ''),
            'promo_en' => (string) ($data['promo_en'] ?? ''),
            // the two switches say nothing when they are off: only a form that has them may change them
            ...($request->boolean('promo_form') ? ['promo_on' => $request->boolean('promo_on'), 'promo_closable' => $request->boolean('promo_closable')] : []),
            'pixel_id' => $data['pixel_id'] ?? null,
            'ga4_id' => $data['ga4_id'] ?? null,
            ...(isset($data['price_display']) ? ['price_display' => $data['price_display']] : []),
        ]);

        return $this->saved($request, 'اتحفظت الإعدادات', url('/admin/settings'));
    }
}
