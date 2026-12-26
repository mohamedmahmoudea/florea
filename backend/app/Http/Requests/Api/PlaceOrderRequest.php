<?php

namespace App\Http\Requests\Api;

use App\Models\Product;
use App\Models\Setting;
use App\Services\SizeLine;
use App\Support\Phone;
use App\Support\Today;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlaceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $isCustom = 'required_if:items.*.kind,custom';

        return [
            // Honeypot: real visitors never fill this.
            'website' => ['nullable', 'string', 'max:0'],
            'client_ref' => ['required', 'uuid'],
            'customer' => ['required', 'array'],
            'customer.name' => ['required', 'string', 'min:2', 'max:80'],
            'customer.phone' => ['required', 'string', 'max:30', function (string $a, mixed $v, Closure $fail) {
                if (! is_string($v) || Phone::normalize($v) === null) {
                    $fail('رقم الموبايل مش صحيح.');
                }
            }],
            // optional, and never a reason to refuse an order: what is not an address is dropped (App\Support\Email)
            'customer.email' => ['nullable'],
            'customer.governorate' => ['required', 'string', Rule::in(Setting::current()->governorates ?? [])],
            'customer.wanted_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.Today::date()->addDays(365)->toDateString()],
            // never a reason to refuse an order: what is not a Google Maps link is dropped (MapLink)
            'customer.map_url' => ['nullable'],
            'customer.notes' => ['nullable', 'string', 'max:500'],
            // a sister shop's code, with the two numbers the customer saw: an order is never saved at another total (FamilyOffers::confirm)
            'family' => ['sometimes', 'array'],
            'family.token' => ['required_with:family', 'string', 'max:400'],
            'family.items_total' => ['required_with:family', 'integer', 'min:0'],
            'family.discount' => ['required_with:family', 'integer', 'min:0'],
            // the month's code of a signed-in account, with the same two numbers (MonthlyOffer::confirm)
            'monthly' => ['sometimes', 'array'],
            'monthly.code' => ['required_with:monthly', 'string', 'max:40'],
            'monthly.items_total' => ['required_with:monthly', 'integer', 'min:0'],
            'monthly.discount' => ['required_with:monthly', 'integer', 'min:0'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*' => ['array'],
            'items.*.kind' => ['required', Rule::in(['product', 'custom'])],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:20'],
            'items.*.product_id' => ['bail', 'required_if:items.*.kind,product', 'nullable', 'string', function (string $a, mixed $v, Closure $fail) {
                if (is_string($v) && ! $this->orderable($v)) {
                    $fail('المنتج ده مش متاح.');
                }
            }],
            // which size, or a special one: what it costs and whether it can be ordered is OrderPlacer's to say (SizeLine)
            ...SizeLine::rules(),
            'items.*.colors' => ['nullable', 'string', 'max:120'],
            'items.*.card_text' => ['nullable', 'string', 'max:200'],
            'items.*.photo' => ['nullable', 'string', 'max:120'],
            'items.*.spec' => [$isCustom, 'nullable', 'array'],
            'items.*.spec.type' => [$isCustom, 'nullable', 'string', 'max:80'],
            'items.*.spec.colors' => ['nullable', 'array', 'max:10'],
            'items.*.spec.colors.*' => ['string', 'max:40'],
            'items.*.spec.occ' => ['nullable', 'string', 'max:80'],
            'items.*.spec.card' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return SizeLine::messages();
    }

    private ?array $orderableIds = null;

    /** Only visible products (in a visible category) that have an image can be ordered. */
    private function orderable(string $id): bool
    {
        $this->orderableIds ??= Product::query()
            ->where('visible', true)
            ->whereHas('category', fn ($q) => $q->where('visible', true))
            ->get(['id', 'images'])
            ->filter(fn ($p) => ! empty($p->images))
            ->pluck('id')->all();

        return in_array($id, $this->orderableIds, true);
    }
}
