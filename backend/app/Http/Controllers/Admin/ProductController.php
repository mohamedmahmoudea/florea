<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\Responds;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSize;
use App\Reports\Words;
use App\Services\SizesForm;
use App\Support\Fmt;
use App\Support\ProductNeeds;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    use Responds;

    private const NO_IMAGE_MSG = 'ضيف صورة الأول، المنتج مايظهرش في المتجر من غير صورة.';

    private const PERCENT_MSG = ['discount_percent.*' => 'الخصم رقم صحيح من 1 لـ '.Product::MAX_DISCOUNT.'.', 'percent.*' => 'الخصم رقم صحيح من 1 لـ '.Product::MAX_DISCOUNT.'.'];

    public function index(Request $request)
    {
        $cat = (string) $request->query('cat', '');
        $discount = in_array($request->query('discount'), ['on', 'off'], true) ? $request->query('discount') : '';
        $need = ProductNeeds::has($request->query('need')) ? $request->query('need') : '';
        $all = Product::query()->with('category', 'sizes')->orderBy('sort')->orderBy('id')->get();
        $lacking = $need === '' ? null : tap(Product::query(), fn ($q) => ProductNeeds::apply($q, $need))->pluck('id')->flip();
        $products = $all->when($cat !== '', fn ($list) => $list->where('category_id', $cat))
            ->when($lacking !== null, fn ($list) => $list->filter(fn (Product $p) => isset($lacking[$p->id])))
            ->when($discount !== '', fn ($list) => $list->filter(fn (Product $p) => ($p->struckPrice() !== null) === ($discount === 'on')));

        return view('admin.products.index', [
            'tab' => 'products',
            'products' => $products,
            'categories' => Category::orderBy('sort')->orderBy('id')->get(),
            'cat' => $cat,
            'discount' => $discount,
            'need' => $need,
            // «خصم على الكل» works on the whole shop, whatever is filtered: its window counts and previews from these
            'prices' => $all->map(fn (Product $p) => ['id' => $p->id, 'name' => $p->name_ar, 'hidden' => ! $p->visible] + self::prices($p))->values(),
        ]);
    }

    /**
     * One percent off for the ticked products, or for every product; null takes it off. The typed prices are never touched.
     * Each product is saved through its model, so the store's pages are rebuilt, once for the whole request (AppServiceProvider).
     */
    public function discount(Request $request)
    {
        $data = $request->validate([
            'all' => ['sometimes', 'boolean'],
            'ids' => ['exclude_if:all,true', 'required', 'array', 'min:1', 'max:5000'],
            'ids.*' => ['string', 'max:60'],
            'percent' => ['present', 'nullable', 'integer', 'between:1,'.Product::MAX_DISCOUNT],
        ], self::PERCENT_MSG + ['ids.*' => 'حدد منتج واحد على الأقل.']);
        $percent = isset($data['percent']) ? (int) $data['percent'] : null;

        $products = DB::transaction(function () use ($data, $percent) {
            $products = Product::query()->with('sizes')->when(! ($data['all'] ?? false), fn ($q) => $q->whereIn('id', $data['ids']))
                ->when($percent === null, fn ($q) => $q->whereNotNull('discount_percent')) // only what there is to take off
                ->lockForUpdate()->get();
            $products->each(fn (Product $p) => $p->update(['discount_percent' => $percent]));

            return $products;
        });
        if ($products->isEmpty()) {
            throw ValidationException::withMessages(['ids' => $percent ? 'المنتجات دي مابقتش موجودة. حدّث الصفحة.' : 'مفيش خصم على المنتجات دي.']);
        }

        $count = Words::products($products->count());
        $message = $percent ? "خصم {$percent}% بقى شغّال على {$count}." : "اتشال الخصم من {$count}.";
        $typed = $percent ? 0 : $products->filter(fn (Product $p) => $p->struckPrice() !== null)->count();
        if ($typed) {
            $message .= ' لسه فيه '.Words::products($typed).' بسعر قديم متشطّب مكتوب في صفحة التعديل.';
        }

        return response()->json(['message' => $message, 'items' => $products->mapWithKeys(fn (Product $p) => [$p->id => self::prices($p)])]);
    }

    /**
     * `typed` is what the price a customer sees is worked out from: the product's, or its cheapest size's. `sizes`, only when it has
     * any, let the window work out the from price at another percent: a size with a percent of its own does not follow the product's.
     *
     * @return array<string, mixed>
     */
    private static function prices(Product $p): array
    {
        $of = $p->fromSize() ?? $p;
        $sizes = $p->sized() ? ['sizes' => $p->sizes->map(fn (ProductSize $z) => ['price' => (int) $z->price, 'percent' => $z->discount_percent, 'ok' => $z->ok()])->values()] : [];

        return ['typed' => (int) $of->price, 'old' => $of->old_price === null ? null : (int) $of->old_price, 'percent' => $p->discount_percent, 'price' => $p->salePrice(), 'struck' => $p->struckPrice()] + $sizes;
    }

    /** What the save says: the price a customer sees, so a typed price with a discount on it never looks lost. */
    private static function savedMessage(Product $p): string
    {
        return 'تم الحفظ. السعر على الموقع دلوقتي '.($p->sized() ? 'بيبدأ من ' : '').number_format($p->salePrice()).' ج.م'
            .($p->discount_percent && $p->fromSize()?->discount_percent === null ? " (بعد خصم {$p->discount_percent}%)" : '').'.'.($p->visible ? '' : ' المنتج لسه مخفي.');
    }

    public function create(Request $request)
    {
        return view('admin.products.form', [
            'tab' => 'products',
            'product' => new Product(['price' => 0, 'lead_days' => 3, 'visible' => false, 'best' => false, 'is_new' => true, 'category_id' => $request->query('cat')]),
            'categories' => Category::orderBy('sort')->orderBy('id')->get(),
            'isNew' => true,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->fields($request, null);
        $data['sub'] = $this->groupOf($data);
        $data['visible'] = false; // a product with no images is never public
        $data['best'] = $request->boolean('best');
        $data['is_new'] = $request->boolean('is_new');
        $data['images'] = [];
        $data['sort'] = ((int) Product::withTrashed()->max('sort')) + 1;
        $sizes = SizesForm::take($request, $data);
        $product = DB::transaction(function () use ($data, $sizes) {
            $product = Product::create($data);
            $sizes === null || SizesForm::save($product, $sizes);

            return $product;
        });

        return $this->done($request, 'اتضاف المنتج. ضيف صوره من تحت.', url('/admin/products/'.$product->id.'/edit'));
    }

    public function edit(Product $product)
    {
        return view('admin.products.form', [
            'tab' => 'products',
            'product' => $product,
            'categories' => Category::orderBy('sort')->orderBy('id')->get(),
            'isNew' => false,
        ]);
    }

    public function update(Request $request, Product $product)
    {
        $data = $this->fields($request, $product);
        $data['sub'] = $this->groupOf($data);
        $data['visible'] = $request->boolean('visible');
        if ($data['visible'] && empty($product->images)) {
            throw ValidationException::withMessages(['visible' => self::NO_IMAGE_MSG]);
        }
        $data['best'] = $request->boolean('best');
        $data['is_new'] = $request->boolean('is_new');
        $sizes = SizesForm::take($request, $data);
        $saved = DB::transaction(function () use ($product, $data, $sizes) {
            $product->update($data);

            return $sizes === null ? null : SizesForm::save($product, $sizes);
        });

        if ($request->expectsJson()) {
            return response()->json(['message' => self::savedMessage($product)] + ($saved === null ? [] : ['sizes' => $saved]));
        }

        return redirect('/admin/products/'.$product->id.'/edit')->with('status', self::savedMessage($product));
    }

    public function toggle(Request $request, Product $product)
    {
        $field = $request->validate(['field' => ['required', Rule::in(['visible', 'best', 'is_new'])]])['field'];
        if ($field === 'visible' && ! $product->visible && empty($product->images)) {
            return response()->json(['message' => self::NO_IMAGE_MSG, 'errors' => ['visible' => [self::NO_IMAGE_MSG]]], 422);
        }
        $product->update([$field => ! $product->{$field}]);

        return response()->json(['visible' => (bool) $product->visible, 'best' => (bool) $product->best, 'is_new' => (bool) $product->is_new]);
    }

    public function destroy(Request $request, Product $product)
    {
        $product->delete();

        return $this->done($request, 'اتشال المنتج', url('/admin/products'));
    }

    /** A group only counts inside its own category, so moving a piece to another category clears it. */
    private function groupOf(array $data): ?string
    {
        $sub = $data['sub'] ?? null;

        return isset(config('florea.product_groups')[$data['category_id']][$sub ?? '']) ? $sub : null;
    }

    /** The form, checked. «من غير خصم» clears the percent whatever its field still holds; a post without either leaves it alone. */
    private function fields(Request $request, ?Product $product): array
    {
        $numbers = ['price', 'old_price', 'discount_percent', 'cost'];
        $request->merge(array_map(Fmt::latin(...), $request->only($numbers)));
        if ($request->has('discount_on') && ! $request->boolean('discount_on')) {
            $request->merge(['discount_percent' => null]);
        }
        SizesForm::clean($request);
        $data = Validator::make($request->all(), $this->rules($product) + SizesForm::rules($request), self::PERCENT_MSG + SizesForm::messages() + [
            'cost.*' => 'التكلفة رقم صحيح من غير كسور، أو سيبها فاضية.',
            'id.regex' => 'الكود حروف إنجليزي صغيرة وأرقام وشرطة بينهم بس (مثلًا rose-box).',
        ])->after(SizesForm::after(...))->validate();
        unset($data['discount_on']);

        return $data;
    }

    /** @return array<string, mixed> */
    private function rules(?Product $product): array
    {
        $rules = [
            'name_ar' => ['required', 'string', 'max:120'],
            'name_en' => ['required', 'string', 'max:120'],
            'desc_ar' => ['required', 'string', 'max:2000'],
            'desc_en' => ['required', 'string', 'max:2000'],
            'price' => ['required', 'integer', 'min:1', 'max:100000'],
            'old_price' => ['nullable', 'integer', 'gt:price', 'max:100000'],
            'discount_on' => ['sometimes', 'boolean'],
            'discount_percent' => ['nullable', 'required_if:discount_on,1', 'integer', 'between:1,'.Product::MAX_DISCOUNT],
            // optional, for the profit report only: the store never sees it
            'cost' => ['nullable', 'integer', 'min:0', 'max:'.Product::MAX_COST],
            'lead_days' => ['required', 'integer', 'min:1', 'max:30'],
            'category_id' => ['required', 'string', Rule::exists('categories', 'id')],
            'sub' => ['nullable', 'string', 'max:30'],
        ];
        if ($product === null) {
            $rules['id'] = ['required', 'string', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', 'min:2', 'max:60', Rule::unique('products', 'id')];
        }

        return $rules;
    }
}
