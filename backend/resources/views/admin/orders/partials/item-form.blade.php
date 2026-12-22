@php use App\Support\Fmt; @endphp
<details class="oitem__edit">
  <summary>عدّل الألوان والسعر والكمية والتكلفة</summary>
  <form method="post" action="{{ url('/admin/orders/'.$order->id.'/items/'.$it->id) }}" data-ajax class="stack" style="margin-top:12px">
    @csrf @method('PATCH')
    <input type="hidden" name="seen" value="{{ \App\Services\OrderItemEditor::itemStamp($it) }}">
    <div class="field"><label for="il-{{ $it->id }}">الألوان</label><input type="text" id="il-{{ $it->id }}" name="colors" value="{{ $it->colorsLine() }}" maxlength="255"><p class="hint">مثلًا: أبيض بدل أسود. العميل بيشوف الألوان دي في الفاتورة.</p></div>
    <div class="row row--2">
      <div class="field"><label for="ip-{{ $it->id }}">سعر الواحدة (جنيه)</label><input type="number" id="ip-{{ $it->id }}" name="unit_price" value="{{ $it->unit_price }}" min="0" max="1000000" step="1" inputmode="numeric" placeholder="لسه هيتحدد"></div>
      <div class="field"><label for="iq-{{ $it->id }}">الكمية</label><input type="number" id="iq-{{ $it->id }}" name="qty" value="{{ $it->qty }}" min="1" max="20" step="1" inputmode="numeric" required></div>
    </div>
    <div class="field"><label for="ic-{{ $it->id }}">تكلفة الواحدة عليك (اختياري)</label><input type="number" id="ic-{{ $it->id }}" name="unit_cost" value="{{ $it->unit_cost }}" min="1" max="1000000" step="1" inputmode="numeric" placeholder="مش متسجّلة"><p class="hint">للأرباح بس، والعميل مابيشوفهاش.</p></div>
    <button type="submit" class="btn btn--sm btn--primary">احفظ البند</button>
  </form>
</details>
