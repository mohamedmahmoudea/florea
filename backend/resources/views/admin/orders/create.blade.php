@extends('admin.layout')
@section('title', 'سجّل طلب')
@section('content')
@php use App\Enums\OrderSource; @endphp
<div class="page-head">
  <div><h1>سجّل طلب</h1><p class="lede">للطلبات اللي جت على واتساب أو إنستجرام. هيطلعله كود زي أي طلب.</p></div>
  <div class="actions"><a class="btn btn--sm" href="{{ url('/admin/orders') }}">رجوع للطلبات</a></div>
</div>

<form method="post" action="{{ url('/admin/orders') }}" data-ajax data-items data-deposit="{{ $depositPercent }}" class="stack">
  @csrf
  <section class="card stack" aria-labelledby="h-c">
    <h2 id="h-c">العميل</h2>
    <div class="field"><label for="source">الطلب جه منين</label>
      <select id="source" name="source" required>@foreach (OrderSource::adminChoices() as $s)<option value="{{ $s->value }}">{{ $s->label() }}</option>@endforeach</select></div>
    <div class="row row--2">
      <div class="field"><label for="c-name">الاسم</label><input type="text" id="c-name" name="customer[name]" maxlength="80" required autocomplete="off"></div>
      <div class="field"><label for="c-phone">التليفون</label><input type="tel" id="c-phone" name="customer[phone]" dir="ltr" inputmode="tel" maxlength="30" placeholder="01012345678" required autocomplete="off"></div>
    </div>
    <div class="field"><label for="c-email">الإيميل (اختياري)</label><input type="email" id="c-email" name="customer[email]" dir="ltr" inputmode="email" maxlength="190" autocomplete="off"><p class="hint">لو كتبته هيوصله تأكيد الطلب وكل ما الحالة تتغيّر (حسب صفحة «الميلات»).</p></div>
    <div class="field"><label for="c-gov">المحافظة</label>
      <select id="c-gov" name="customer[governorate]" required><option value="">اختار المحافظة</option>@foreach ($governorates as $g)<option value="{{ $g }}">{{ $g }}</option>@endforeach</select></div>
    <div class="field"><label for="c-addr">العنوان</label><textarea id="c-addr" name="customer[address]" maxlength="500"></textarea></div>
    <div class="field"><label for="c-notes">ملاحظات</label><textarea id="c-notes" name="customer[notes]" maxlength="500"></textarea></div>
  </section>

  <section class="card stack" aria-labelledby="h-i">
    <h2 id="h-i">البنود</h2>
    <div data-rows class="stack"></div>
    <button type="button" class="btn btn--sm" data-add-item>+ زوّد بند</button>
    <template data-item-tpl>
      <fieldset class="irow" data-row>
        <legend class="sr">بند</legend>
        <div class="between"><strong data-row-title>بند</strong><button type="button" class="btn btn--sm btn--danger" data-remove-item>شيل البند</button></div>
        <div class="field"><label for="k-__i__">نوعه</label>
          <select id="k-__i__" name="items[__i__][kind]" data-kind><option value="product">منتج من المتجر</option><option value="custom">هدية مخصوصة</option></select></div>
        <div class="field" data-for="product"><label for="p-__i__">المنتج</label>
          <select id="p-__i__" name="items[__i__][product_id]" data-product><option value="">اختار المنتج</option>
            @foreach ($products as $p)<option value="{{ $p->id }}" data-base="{{ $p->salePrice() }}">{{ $p->name_ar }} — {{ $p->sized() ? 'من ' : '' }}{{ $p->salePrice() }} جنيه@if ($p->discount_percent && ! $p->sized()) (بعد خصم {{ $p->discount_percent }}%)@endif</option>@endforeach</select></div>
        <div data-for="product">@include('admin.orders.partials.size-fields', ['id' => 'z-__i__', 'n' => fn (string ...$k) => 'items[__i__]['.implode('][', $k).']'])</div>
        <div class="field" data-for="custom" hidden><label for="t-__i__">الوصف</label><textarea id="t-__i__" name="items[__i__][spec][text]" maxlength="200" placeholder="مثلًا: بوكيه بألوان الفرح" disabled></textarea></div>
        <div class="row row--2">
          <div class="field"><label for="u-__i__">السعر (جنيه)</label><input type="number" id="u-__i__" name="items[__i__][unit_price]" min="0" max="1000000" step="1" inputmode="numeric" data-price placeholder="سعر المنتج"><p class="hint" data-price-hint>سيبه فاضي عشان السعر لسه هيتحدد أو يتاخد من المنتج.</p></div>
          <div class="field"><label for="q-__i__">الكمية</label><input type="number" id="q-__i__" name="items[__i__][qty]" min="1" max="20" step="1" value="1" inputmode="numeric" data-qty required></div>
        </div>
        <div class="field" data-for="product"><label for="cl-__i__">الألوان (اختياري)</label><input type="text" id="cl-__i__" name="items[__i__][colors]" maxlength="120" autocomplete="off"></div>
        <div class="field"><label for="cd-__i__">كلام الكارت (اختياري)</label><input type="text" id="cd-__i__" name="items[__i__][card_text]" maxlength="200"></div>
      </fieldset>
    </template>
    <script type="application/json" data-size-choices>{!! json_encode((object) $products->mapWithKeys(fn ($p) => [$p->id => \App\Support\SizeChoices::of($p)])->filter()->all(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
  </section>

  <section class="card stack" aria-labelledby="h-m">
    <h2 id="h-m">الشحن والتسليم</h2>
    <div class="row row--3">
      <div class="field"><label for="shipping_fee">الشحن (جنيه)</label><input type="number" id="shipping_fee" name="shipping_fee" min="0" max="1000000" step="1" value="0" inputmode="numeric" data-ship></div>
      <div class="field"><label for="discount">الخصم (جنيه)</label><input type="number" id="discount" name="discount" min="0" max="1000000" step="1" value="0" inputmode="numeric" data-disc></div>
      <div class="field"><label for="due_date">تاريخ التسليم</label><input type="date" id="due_date" name="due_date"><p class="hint">فاضي = بيتحسب لوحده.</p></div>
    </div>
    <p class="sum" data-sum aria-live="polite"></p>
    <button type="submit" class="btn btn--primary btn--block">سجّل الطلب</button>
  </section>
</form>
@endsection
@push('scripts')
<script src="{{ url('admin/order-sizes.js') }}?v={{ filemtime(public_path('admin/order-sizes.js')) }}" defer></script>
@endpush
