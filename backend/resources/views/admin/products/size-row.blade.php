{{-- One size in the product's form. $i its number in the post ('__i__' in the template sizes.js copies), $z a ProductSize, saved or empty. --}}
@php
    $n = "sizes[$i]";
    $mode = $z->discount_percent === null ? 'same' : ($z->discount_percent === 0 ? 'none' : 'own');
@endphp
<fieldset class="irow zrow" data-row data-size data-index="{{ $i }}">
  <legend class="sr">مقاس</legend>
  <input type="hidden" name="{{ $n }}[id]" value="{{ $z->id }}">
  <input type="hidden" name="{{ $n }}[stock_was]" value="{{ $z->stock }}">
  <div class="zrow__head">
    <strong data-row-title>{{ $z->name_ar ?: 'مقاس جديد' }}</strong>
    <div class="zrow__tools">
      <button type="button" class="btn btn--sm" data-size-up aria-label="حرّك المقاس لفوق"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5M6 11l6-6 6 6"/></svg></button>
      <button type="button" class="btn btn--sm" data-size-down aria-label="حرّك المقاس لتحت"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M6 13l6 6 6-6"/></svg></button>
      <button type="button" class="btn btn--sm" data-size-copy>كرّره</button>
      <button type="button" class="btn btn--sm btn--danger" data-size-remove>امسحه</button>
    </div>
  </div>
  <div class="field"><label for="zn-{{ $i }}">اسم المقاس</label><input type="text" id="zn-{{ $i }}" name="{{ $n }}[name_ar]" value="{{ $z->name_ar }}" maxlength="80" autocomplete="off" placeholder="مثلًا: كبير" data-size-name></div>
  <div class="zrow__two">
    <div class="field"><label for="zp-{{ $i }}">السعر (ج.م)</label><input type="text" id="zp-{{ $i }}" name="{{ $n }}[price]" value="{{ $z->price }}" maxlength="6" inputmode="numeric" autocomplete="off" data-number data-size-price></div>
    <div class="field"><label for="zs-{{ $i }}">الجاهز منه</label><input type="text" id="zs-{{ $i }}" name="{{ $n }}[stock]" value="{{ $z->stock }}" maxlength="4" inputmode="numeric" autocomplete="off" data-number placeholder="بالطلب"></div>
  </div>
  <p class="hint" data-size-site hidden></p>
  <div class="zrow__two zrow__checks">
    <label class="check"><input type="checkbox" name="{{ $n }}[available]" value="1" @checked($z->available)> متاح للبيع</label>
    <label class="check"><input type="radio" name="size_default" value="{{ $i }}" @checked($z->is_default)> مختار من الأول</label>
  </div>
  <details class="guide">
    <summary><b>الأبعاد وباقي التفاصيل</b></summary>
    @include('admin.products.measures', ['n' => $n, 'id' => 'z'.$i, 'd' => $z->getAttributes()])
    <div class="field"><label for="ze-{{ $i }}">الاسم بالإنجليزي</label><input type="text" id="ze-{{ $i }}" name="{{ $n }}[name_en]" value="{{ $z->name_en }}" dir="ltr" maxlength="80" autocomplete="off" placeholder="Large"></div>
    <div class="zrow__two">
      <div class="field"><label for="zo-{{ $i }}">السعر القديم المتشطّب</label><input type="text" id="zo-{{ $i }}" name="{{ $n }}[old_price]" value="{{ $z->old_price }}" maxlength="6" inputmode="numeric" autocomplete="off" data-number data-size-old></div>
      <div class="field"><label for="zc-{{ $i }}">التكلفة (ج.م)</label><input type="text" id="zc-{{ $i }}" name="{{ $n }}[cost]" value="{{ $z->cost }}" maxlength="6" inputmode="numeric" autocomplete="off" data-number placeholder="زي المنتج"></div>
      <div class="field"><label for="zd-{{ $i }}">الخصم</label><select id="zd-{{ $i }}" name="{{ $n }}[discount]" data-size-discount>@foreach (['same' => 'زي خصم المنتج', 'none' => 'من غير خصم', 'own' => 'خصم للمقاس ده'] as $k => $label)<option value="{{ $k }}" @selected($mode === $k)>{{ $label }}</option>@endforeach</select></div>
      <div class="field" data-size-percent @if ($mode !== 'own') hidden @endif><label for="zq-{{ $i }}">نسبة الخصم %</label><input type="text" id="zq-{{ $i }}" name="{{ $n }}[discount_percent]" value="{{ $z->discount_percent ?: '' }}" maxlength="2" inputmode="numeric" autocomplete="off" data-number></div>
      <div class="field"><label for="zl-{{ $i }}">أيام التجهيز</label><input type="text" id="zl-{{ $i }}" name="{{ $n }}[lead_days]" value="{{ $z->lead_days }}" maxlength="2" inputmode="numeric" autocomplete="off" data-number placeholder="زي المنتج"></div>
      <div class="field"><label for="zk-{{ $i }}">كود المقاس (SKU)</label><input type="text" id="zk-{{ $i }}" name="{{ $n }}[sku]" value="{{ $z->sku }}" dir="ltr" maxlength="60" autocomplete="off"></div>
    </div>
    <div class="field"><label for="za-{{ $i }}">ملاحظة للعميل</label><input type="text" id="za-{{ $i }}" name="{{ $n }}[note_ar]" value="{{ $z->note_ar }}" maxlength="300" autocomplete="off" placeholder="مثلًا: يناسب ترابيزة 4 أفراد"></div>
    <div class="field"><label for="zb-{{ $i }}">الملاحظة بالإنجليزي</label><input type="text" id="zb-{{ $i }}" name="{{ $n }}[note_en]" value="{{ $z->note_en }}" dir="ltr" maxlength="300" autocomplete="off"></div>
    <div class="field" data-size-photos data-name="{{ $n }}[images][]" data-picked='@json($photos ?? [])'><span class="label">صور المقاس ده</span><p class="hint">علّم على صوره من صور المنتج. من غير اختيار بتظهر كل الصور.</p><div class="zphotos"></div></div>
  </details>
</fieldset>
