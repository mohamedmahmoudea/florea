<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\Responds;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Setting;
use App\Support\Popup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** «المزيد ← نافذة العروض»: the store's first-visit popup (App\Support\Popup, docs/POPUP.md). */
class PopupController extends Controller
{
    use Responds;

    public function edit()
    {
        return view('admin.popup', [
            'tab' => 'more',
            'p' => Popup::normalize(Setting::current()->popup),
            'products' => Product::query()->with(['category', 'sizes'])->orderBy('sort')->orderBy('id')->get(['id', 'name_ar', 'price', 'old_price', 'discount_percent', 'visible', 'category_id', 'sizes_on']),
        ]);
    }

    public function update(Request $request)
    {
        $items = array_values(array_unique(array_filter((array) $request->input('items', []), 'is_string')));
        $on = $request->boolean('on');
        $style = $request->input('style');

        $validator = Validator::make($request->all(), [
            'style' => ['required', Rule::in(Popup::STYLES)],
            'product' => ['nullable', 'string', Rule::exists('products', 'id')],
            'items' => ['nullable', 'array'],
            'items.*' => ['string'],
            'title_ar' => ['nullable', 'string', 'max:80'],
            'title_en' => ['nullable', 'string', 'max:80'],
            'cta_ar' => ['nullable', 'string', 'max:40'],
            'cta_en' => ['nullable', 'string', 'max:40'],
            'link' => ['nullable', 'string', 'max:300'],
            'start' => ['nullable', 'date_format:Y-m-d'],
            'end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start'],
            'repeat' => ['sometimes', Rule::in(Popup::REPEAT)],
            'days' => ['sometimes', 'nullable', 'required_if:repeat,days', 'integer', 'between:1,'.Popup::MAX_DAYS],
        ], [
            'style.*' => 'اختار شكل النافذة.',
            'product.exists' => 'المنتج ده مش موجود.',
            'end.after_or_equal' => 'يوم النهاية لازم يكون بعد يوم البداية أو نفس اليوم.',
            'repeat.*' => 'اختار إمتى تظهر للزائر نفسه.',
            'days.*' => 'اكتب عدد أيام من 1 لـ '.Popup::MAX_DAYS.'.',
            'date_format' => 'اكتب التاريخ صح.',
            'max' => 'الكلام أطول من المسموح.',
        ]);
        $validator->after(function ($v) use ($request, $on, $style, $items) {
            if ($style === 'list') {
                if ($on && trim((string) $request->input('title_ar')) === '') {
                    $v->errors()->add('title_ar', 'اكتب عنوان النافذة بالعربي.');
                }
                // every line is a product with a real discount: the bag and the order charge exactly what the list says
                $real = Product::query()->whereIn('id', $items)->where('visible', true)->with('sizes')->get()->filter(fn ($p) => $p->struckPrice() !== null)->count();
                if (count($items) > Popup::MAX_ITEMS) {
                    $v->errors()->add('items', 'اختار لحد '.Popup::MAX_ITEMS.' عروض بس.');
                } elseif ($real !== count($items)) {
                    $v->errors()->add('items', 'فيه منتج من اللي اخترتهم مش ظاهر أو مفيش عليه خصم. اعمل الخصم من «المنتجات» الأول.');
                } elseif ($on && $items === []) {
                    $v->errors()->add('items', 'اختار عرض واحد على الأقل. العرض هو منتج ظاهر وعليه خصم.');
                }
            }
            if ($style === 'photo' && $on && ! $request->filled('product')) {
                $v->errors()->add('product', 'اختار المنتج اللي هيظهر في النافذة.');
            }
            if (! Popup::linkOk(trim((string) $request->input('link')))) {
                $v->errors()->add('link', 'اللينك لازم يبدأ بـ https:// أو يكون صفحة من المتجر تبدأ بـ / أو #.');
            }
            if (trim((string) $request->input('link')) !== '' && trim((string) $request->input('cta_ar')) === '') {
                $v->errors()->add('cta_ar', 'اكتب كلمة الزرار بالعربي، أو امسح اللينك.');
            }
        });
        $data = $validator->validate();

        $current = Popup::normalize(Setting::current()->popup);
        Setting::current()->update(['popup' => Popup::normalize([
            'on' => $on,
            'style' => $data['style'],
            'product' => $data['product'] ?? $current['product'],
            'title' => ['ar' => trim((string) ($data['title_ar'] ?? '')), 'en' => trim((string) ($data['title_en'] ?? ''))],
            'items' => $data['style'] === 'list' ? $items : $current['items'],
            'cta' => ['ar' => trim((string) ($data['cta_ar'] ?? '')), 'en' => trim((string) ($data['cta_en'] ?? ''))],
            'link' => trim((string) ($data['link'] ?? '')),
            'start' => $data['start'] ?? null,
            'end' => $data['end'] ?? null,
            'repeat' => $data['repeat'] ?? $current['repeat'],
            'days' => $data['days'] ?? $current['days'],
        ])]);

        return $this->saved($request, $on ? 'اتحفظت النافذة، وهتظهر في المتجر خلال دقيقة' : 'النافذة اتقفلت، ومش هتظهر لحد في المتجر', url('/admin/popup'));
    }
}
