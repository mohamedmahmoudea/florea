{{-- «المقاسات والأسعار», «المقاسات والأبعاد», the handmade notice and the special size (docs/SIZES.md; App\Services\SizesForm, public/admin/sizes.js) --}}
@php
    use App\Models\ProductSize;
    use App\Support\CustomSize;
    use App\Support\Dimensions;
    use App\Support\Handmade;
    $rows = $product->exists ? $product->sizes : collect();
    $urls = $product->exists ? array_combine($product->images ?? [], $product->imageUrls()) : [];
    $c = $product->custom_size ?? [];
    $side = fn ($k) => isset($c[$k]) ? Dimensions::plain($c[$k]) : '';
@endphp
<section class="sizes" data-sizes aria-labelledby="h-sizes">
  <input type="hidden" name="sizes_form" value="1">
  <h2 id="h-sizes">المقاسات والأسعار</h2>
  <input type="hidden" name="sizes_on" value="0">
  <label class="check"><input type="checkbox" name="sizes_on" value="1" data-sizes-on @checked($product->sizes_on)> المنتج ده بيتباع بأكتر من مقاس</label>
  <div data-sizes-list @unless ($product->sizes_on) hidden @endunless>
    <p class="hint">العميل لازم يختار مقاس قبل ما يطلب، وكل مقاس بسعره. «الجاهز منه» فاضي معناه إنه بيتعمل بالطلب.</p>
    <div class="stack" data-size-rows>@foreach ($rows as $i => $z)@include('admin.products.size-row', ['i' => $i, 'z' => $z, 'photos' => array_values(array_intersect_key($urls, array_flip($z->images ?? [])))])@endforeach</div>
    <template data-size-tpl>@include('admin.products.size-row', ['i' => '__i__', 'z' => new ProductSize, 'photos' => []])</template>
    <div class="field" style="margin:12px 0"><button type="button" class="btn btn--sm" data-size-add>+ ضيف مقاس</button><input type="hidden" name="sizes" value="" disabled></div>
    <div class="field"><label for="price_display">شكل السعر على الكارت</label>
      <select id="price_display" name="price_display">
        <option value="">زي باقي المتجر</option>
        <option value="from" @selected($product->price_display === 'from')>يبدأ من 150 ج.م</option>
        <option value="range" @selected($product->price_display === 'range')>150 – 450 ج.م</option>
      </select></div>
  </div>

  <div data-dims @if ($product->sizes_on) hidden @endif>
    <h2>المقاسات والأبعاد</h2>
    <p class="hint">اختياري، لو المنتج مقاس واحد. بتظهر في صفحة المنتج.</p>
    @include('admin.products.measures', ['n' => 'dims', 'id' => 'dims', 'd' => Dimensions::toFields($product->dims)])
  </div>

  <h2>المقاس الخاص</h2>
  <input type="hidden" name="custom[on]" value="0">
  <label class="check"><input type="checkbox" name="custom[on]" value="1" data-custom-on @checked($c['on'] ?? false)> العميل يقدر يطلب مقاس خاص</label>
  <div data-custom @unless ($c['on'] ?? false) hidden @endunless>
    <p class="hint">بيكتب الطول والعرض بالسنتيمتر واللون وملاحظاته. الخصومات مابتنزلش عليه.</p>
    <div class="field" role="radiogroup" aria-labelledby="l-custom"><span class="label" id="l-custom">سعره</span>
      <div class="opts opts--two">
        <label class="opt"><input type="radio" name="custom[mode]" value="quote" @checked(($c['mode'] ?? 'quote') === 'quote')><span>أحدده بعد الطلب</span></label>
        <label class="opt"><input type="radio" name="custom[mode]" value="area" @checked(($c['mode'] ?? '') === 'area')><span>بالمتر المربع</span></label>
      </div>
    </div>
    <div class="row row--3" data-area @if (($c['mode'] ?? '') !== 'area') hidden @endif>
      <div class="field"><label for="cs-per">سعر المتر المربع</label><input type="text" id="cs-per" name="custom[per]" value="{{ $c['per'] ?? '' }}" maxlength="6" inputmode="numeric" autocomplete="off" data-number></div>
      <div class="field"><label for="cs-min">أقل سعر</label><input type="text" id="cs-min" name="custom[min]" value="{{ $c['min'] ?? '' }}" maxlength="6" inputmode="numeric" autocomplete="off" data-number></div>
      <div class="field"><label for="cs-extra">مبلغ بيتزوّد</label><input type="text" id="cs-extra" name="custom[extra]" value="{{ $c['extra'] ?? '' }}" maxlength="6" inputmode="numeric" autocomplete="off" data-number></div>
      <p class="hint" data-area-example style="grid-column:1/-1"></p>
    </div>
    <div class="zrow__two">
      <div class="field"><label for="cs-minl">أصغر طول (سم)</label><input type="text" id="cs-minl" name="custom[min_l]" value="{{ $side('min_l') }}" maxlength="7" inputmode="decimal" autocomplete="off"></div>
      <div class="field"><label for="cs-maxl">أكبر طول (سم)</label><input type="text" id="cs-maxl" name="custom[max_l]" value="{{ $side('max_l') }}" maxlength="7" inputmode="decimal" autocomplete="off"></div>
      <div class="field"><label for="cs-minw">أصغر عرض (سم)</label><input type="text" id="cs-minw" name="custom[min_w]" value="{{ $side('min_w') }}" maxlength="7" inputmode="decimal" autocomplete="off"></div>
      <div class="field"><label for="cs-maxw">أكبر عرض (سم)</label><input type="text" id="cs-maxw" name="custom[max_w]" value="{{ $side('max_w') }}" maxlength="7" inputmode="decimal" autocomplete="off"></div>
      <div class="field"><label for="cs-lead">أيام التجهيز</label><input type="text" id="cs-lead" name="custom[lead]" value="{{ $c['lead'] ?? '' }}" maxlength="2" inputmode="numeric" autocomplete="off" data-number placeholder="زي المنتج"></div>
    </div>
  </div>

  <h2>تنويه الشغل اليدوي</h2>
  <input type="hidden" name="handmade_note" value="0">
  <label class="check"><input type="checkbox" name="handmade_note" value="1" data-hand-on @checked($product->handmade_note)> اكتب في صفحة المنتج إن المقاس ممكن يختلف شوية</label>
  <div data-hand @unless ($product->handmade_note) hidden @endunless>
    <div class="field"><label for="handmade_ar">كلام التنويه (اختياري)</label><textarea id="handmade_ar" name="handmade_ar" maxlength="300" placeholder="{{ Handmade::TEXT['ar'] }}">{{ $product->handmade_ar }}</textarea><p class="hint">فاضي = الكلام اللي ظاهر في الخانة.</p></div>
    <div class="field"><label for="handmade_en">التنويه بالإنجليزي (اختياري)</label><textarea id="handmade_en" name="handmade_en" dir="ltr" maxlength="300" placeholder="{{ Handmade::TEXT['en'] }}">{{ $product->handmade_en }}</textarea></div>
  </div>
  <hr class="stitch">
</section>
