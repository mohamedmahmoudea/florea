<?php

namespace App\Http\Requests\Admin;

use App\Services\SizeLine;
use App\Support\Fmt;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The «ضيف منتج» and «بدّل المنتج» window of an order. */
class OrderItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(array_map(Fmt::latin(...), $this->only(['unit_price', 'qty'])));
        $this->merge(SizeLine::typed($this->only(['kind', 'size_id', 'custom_size'])));
    }

    public function rules(): array
    {
        return [
            'seen' => ['required', 'string', 'size:40'],
            'kind' => ['required', Rule::in(['product', 'custom'])],
            'product_id' => ['exclude_unless:kind,product', 'required', 'string', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'text' => ['exclude_unless:kind,custom', 'required', 'string', 'max:200'],
            ...SizeLine::rules(''),
            // a product always has a price; a custom gift's and a special size's may still be on their way
            'unit_price' => [Rule::requiredIf(fn () => $this->input('kind') === 'product' && ! $this->input('custom_size')), 'nullable', 'integer', 'min:0', 'max:1000000'],
            'qty' => ['required', 'integer', 'min:1', 'max:20'],
            'colors' => ['nullable', 'string', 'max:255'],
            'card_text' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return [
            'seen.*' => 'حدّث الصفحة وجرّب تاني.',
            'product_id.required' => 'اختار المنتج.',
            'product_id.exists' => 'المنتج ده اتمسح من المتجر، اختار غيره.',
            'text.required' => 'اكتب وصف للهدية المخصوصة.',
            'text.max' => 'الوصف لحد ٢٠٠ حرف.',
            ...SizeLine::messages(''),
            'unit_price.required' => 'اكتب السعر.',
            'unit_price.integer' => 'اكتب رقم صحيح (من غير كسور).',
            'unit_price.min' => 'الرقم مايكونش بالسالب.',
            'unit_price.max' => 'الرقم كبير قوي.',
            'qty.*' => 'الكمية من ١ لحد ٢٠.',
            'colors.max' => 'الألوان طويلة قوي، اختصرها.',
            'card_text.max' => 'كلام الكارت لحد ٢٠٠ حرف.',
        ];
    }
}
