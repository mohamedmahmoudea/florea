{{-- Which size of the picked product: filled by admin/order-sizes.js, hidden for a product with nothing to choose. $n('size_id') gives a field's name, $id its label's --}}
<div data-size-fields hidden>
  <div class="field"><label for="{{ $id }}-size">المقاس</label><select id="{{ $id }}-size" name="{{ $n('size_id') }}" data-size-pick></select></div>
  <div data-size-special hidden>
    <div class="row row--2">
      <div class="field"><label for="{{ $id }}-l">الطول (سم)</label><input type="text" id="{{ $id }}-l" name="{{ $n('custom_size', 'length') }}" maxlength="7" inputmode="decimal" autocomplete="off" data-special-l></div>
      <div class="field"><label for="{{ $id }}-w">العرض (سم)</label><input type="text" id="{{ $id }}-w" name="{{ $n('custom_size', 'width') }}" maxlength="7" inputmode="decimal" autocomplete="off" data-special-w></div>
    </div>
    <div class="field"><label for="{{ $id }}-sn">ملاحظات المقاس (اختياري)</label><input type="text" id="{{ $id }}-sn" name="{{ $n('custom_size', 'notes') }}" maxlength="300" autocomplete="off"></div>
  </div>
</div>
