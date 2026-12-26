<?php

namespace App\Http\Requests\Admin;

use App\Enums\OrderSource;
use App\Models\Setting;
use App\Services\SizeLine;
use App\Support\Email;
use App\Support\Phone;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_array($this->input('items'))) {
            $this->merge(['items' => array_map(fn ($i) => is_array($i) ? SizeLine::typed($i) : $i, $this->input('items'))]);
        }
    }

    public function rules(): array
    {
        $custom = 'required_if:items.*.kind,custom';

        return [
            // Only the manual channels; "site" and "site_custom" are reserved for the storefront.
            'source' => ['required', Rule::in(array_map(fn (OrderSource $s) => $s->value, OrderSource::adminChoices()))],
            'customer' => ['required', 'array'],
            'customer.name' => ['required', 'string', 'min:2', 'max:80'],
            'customer.phone' => ['required', 'string', 'max:30', function (string $a, mixed $v, Closure $fail) {
                if (! is_string($v) || Phone::normalize($v) === null) {
                    $fail('رقم الموبايل مش صحيح.');
                }
            }],
            'customer.email' => ['nullable', ...Email::RULES],
            'customer.governorate' => ['required', 'string', Rule::in(Setting::current()->governorates ?? [])],
            'customer.address' => ['nullable', 'string', 'max:500'],
            'customer.notes' => ['nullable', 'string', 'max:500'],
            'customer.wanted_date' => ['nullable', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'shipping_fee' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'discount' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*' => ['array'],
            'items.*.kind' => ['required', Rule::in(['product', 'custom'])],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:20'],
            'items.*.unit_price' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'items.*.product_id' => ['required_if:items.*.kind,product', 'nullable', 'string', Rule::exists('products', 'id')->whereNull('deleted_at')],
            ...SizeLine::rules(),
            'items.*.colors' => ['nullable', 'string', 'max:120'],
            'items.*.card_text' => ['nullable', 'string', 'max:200'],
            'items.*.spec' => [$custom, 'nullable', 'array'],
            'items.*.spec.text' => [$custom, 'nullable', 'string', 'max:200'],
            'items.*.spec.card' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return [
            'customer.email.*' => 'الإيميل مش مكتوب صح. صلّحه أو سيبه فاضي.',
            'source.in' => 'المصدر لازم يكون واتساب أو إنستجرام أو تانية.',
            'source.required' => 'اختار الطلب جه منين.',
            'items.required' => 'ضيف بند واحد على الأقل.',
            'items.min' => 'ضيف بند واحد على الأقل.',
            'items.*.spec.text.required_if' => 'اكتب وصف للبند المخصوص.',
            'items.*.product_id.required_if' => 'اختار المنتج.',
            ...SizeLine::messages(),
            'customer.governorate.in' => 'اختار المحافظة من القايمة.',
        ];
    }
}
