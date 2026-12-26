{{-- «ضيف منتج», «بدّل المنتج» and «شيله من الطلب»: one window. order-items.js fills it and shows the money before anything is saved. --}}
@php
    use App\Support\Fmt;
    $today = \App\Support\Today::date();
    $boot = [
        'url' => url('/admin/orders/'.$order->id.'/items'),
        'money' => ['items' => (int) $order->items_total, 'other' => $order->shipping_fee - $order->discount - $order->offCode(), 'paid' => (int) $order->paid],
        'due' => $order->due_date->toDateString(),
        'dueText' => Fmt::date($order->due_date),
        'items' => $order->items->map(fn ($i) => [
            'id' => $i->id, 'product' => $i->product_id, 'name' => $i->fullName(), 'size' => $i->size_id, 'special' => (bool) ($i->size['special'] ?? false), 'price' => $i->unit_price, 'qty' => $i->qty,
            'colors' => $i->colorsLine(), 'occ' => $i->spec['occ'] ?? '', 'card' => (string) $i->card_text,
            'photo' => $i->photo_path ? url('/admin/orders/'.$order->id.'/items/'.$i->id.'/photo') : null,
        ])->values(),
        'products' => $products->map(fn ($p) => [
            'id' => $p->id, 'name' => $p->name_ar, 'find' => $p->name_ar.' '.$p->name_en.' '.$p->id, 'price' => $p->salePrice(), 'was' => $p->struckPrice(),
            'hidden' => ! $p->visible, 'lead' => (int) $p->lead_days, 'ready' => $today->addDays((int) $p->lead_days)->toDateString(),
        ] + (($sizes = \App\Support\SizeChoices::of($p)) ? ['choices' => $sizes] : []))->values(),
    ];
@endphp
@push('dialogs')
<dialog class="dlg" id="item-dlg" aria-labelledby="oi-title">
  <script type="application/json" id="order-items">{!! json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
  <form method="post" action="{{ $boot['url'] }}" data-ajax novalidate>
    @csrf
    <input type="hidden" name="_method" value="POST">
    <input type="hidden" name="seen" value="{{ $seen }}">
    <input type="hidden" name="mode" value="add">
    <input type="hidden" name="item_id" value="">
    <h2 id="oi-title" tabindex="-1"></h2>
    <p class="dlg-note" data-warn hidden></p>
    <a class="btn btn--sm" data-photo target="_blank" rel="noopener" hidden>افتح صورة العميل</a>
    <div class="stack" data-fill>
      <div class="opts opts--two" role="radiogroup" aria-label="نوع البند">
        <label class="opt"><input type="radio" name="kind" value="product" checked><span>منتج من المتجر</span></label>
        <label class="opt"><input type="radio" name="kind" value="custom"><span>هدية مخصوصة</span></label>
      </div>
      <div class="field" data-for="product">
        <label for="oi-search">المنتج</label>
        <input type="hidden" name="product_id" value="">
        <div class="oi-picked" data-picked hidden><span></span><button type="button" class="btn btn--sm" data-repick>غيّره</button></div>
        <div data-choose>
          <input type="search" id="oi-search" placeholder="اكتب جزء من اسم المنتج" autocomplete="off">
          <ul class="oi-list" data-list style="margin-top:8px"></ul>
          <p class="hint" data-none hidden>مفيش منتج بالاسم ده.</p>
        </div>
      </div>
      <div data-for="product">@include('admin.orders.partials.size-fields', ['id' => 'oi', 'n' => fn (string ...$k) => array_shift($k).implode('', array_map(fn ($x) => "[$x]", $k))])</div>
      <div class="field" data-for="custom" hidden><label for="oi-text">وصف الهدية</label><textarea id="oi-text" name="text" maxlength="200" placeholder="مثلًا: بوكيه بألوان الفرح" disabled></textarea></div>
      <div class="row row--2">
        <div class="field"><label for="oi-price">سعر الواحدة (جنيه)</label><input type="text" id="oi-price" name="unit_price" maxlength="7" inputmode="numeric" autocomplete="off"><p class="hint" data-price-hint></p></div>
        <div class="field"><label for="oi-qty">الكمية</label><input type="text" id="oi-qty" name="qty" value="1" maxlength="2" inputmode="numeric" autocomplete="off"></div>
      </div>
      <div class="field"><label for="oi-colors">الألوان (اختياري)</label><input type="text" id="oi-colors" name="colors" maxlength="255"></div>
      <div class="field"><label for="oi-card">كلام الكارت (اختياري)</label><input type="text" id="oi-card" name="card_text" maxlength="200"></div>
      <p class="dlg-note" data-late hidden></p>
    </div>
    <div class="dlg-preview" aria-live="polite" data-money></div>
    <div class="dlg-acts">
      <button type="submit" class="btn btn--primary" data-save></button>
      <button type="button" class="btn" data-close style="grid-column:1/-1">إلغاء</button>
    </div>
  </form>
</dialog>
@endpush
@push('scripts')
<script src="{{ url('admin/order-sizes.js') }}?v={{ filemtime(public_path('admin/order-sizes.js')) }}" defer></script>
<script src="{{ url('admin/order-items.js') }}?v={{ filemtime(public_path('admin/order-items.js')) }}" defer></script>
@endpush
