@extends('admin.layout')
@section('title', 'المنتجات')
@section('content')
@php
  $needs = \App\Support\ProductNeeds::LABELS;
  $to = fn (array $q) => url('/admin/products').(($q = http_build_query(array_filter($q))) !== '' ? '?'.$q : '');
@endphp
<div class="page-head">
  <div><h1>المنتجات</h1><p class="lede">{{ \App\Support\Fmt::digits(\App\Reports\Words::products($products->count())) }}{{ $cat !== '' ? ' في الفئة دي' : '' }}{{ ['on' => ' عليها خصم', 'off' => ' من غير خصم'][$discount] ?? '' }}{{ $need !== '' ? ' '.$needs[$need] : '' }}</p></div>
  <div class="actions actions--tight">
    @if ($prices->isNotEmpty())@include('admin.partials.report-panel', ['action' => '/admin/reports/products', 'title' => 'تقرير المنتجات', 'filters' => ['cat' => $cat, 'discount' => $discount, 'need' => $need], 'live' => ['q' => 'p-search'],
      'lines' => array_filter([$cat !== '' ? ['فئة', $categories->firstWhere('id', $cat)?->name_ar ?? $cat] : null, $discount !== '' ? ['منتجات', $discount === 'on' ? 'عليها خصم' : 'من غير خصم'] : null, $need !== '' ? ['ظاهرة', $needs[$need]] : null])])@endif
    @if ($prices->isNotEmpty())<button type="button" class="btn" data-discount-all><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 5L5 19"/><circle cx="7.5" cy="7.5" r="2.5"/><circle cx="16.5" cy="16.5" r="2.5"/></svg>خصم على الكل</button>@endif
    <a class="btn btn--primary" href="{{ url('/admin/products/create'.($cat !== '' ? '?cat='.urlencode($cat) : '')) }}">+ زوّد منتج</a>
  </div>
</div>

<nav class="chips" aria-label="الفئات">
  <a class="chip" href="{{ $to(['discount' => $discount, 'need' => $need]) }}" @if ($cat === '') aria-current="true" @endif>الكل</a>
  @foreach ($categories as $c)
    <a class="chip" href="{{ $to(['cat' => $c->id, 'discount' => $discount, 'need' => $need]) }}" @if ($cat === $c->id) aria-current="true" @endif>{{ $c->name_ar }}@unless ($c->visible) (مخفية)@endunless</a>
  @endforeach
</nav>

@if ($need !== '')
  <p class="active-filters"><span class="badge badge--lilac">الظاهر في المتجر {{ $needs[$need] }}</span><a href="{{ $to(['cat' => $cat, 'discount' => $discount]) }}">شيل الفلتر</a></p>
@endif
@if ($products->isEmpty() && $need !== '')
  @include('admin.partials.empty-state', ['text' => 'تمام، مفيش منتجات '.$needs[$need].' هنا.', 'cta' => 'شوف كل المنتجات', 'href' => url('/admin/products')])
@elseif ($products->isEmpty() && $discount !== '')
  @include('admin.partials.empty-state', ['text' => $discount === 'on' ? 'مفيش منتجات عليها خصم هنا.' : 'كل المنتجات اللي هنا عليها خصم.', 'cta' => 'شوف كل المنتجات', 'href' => $to(['cat' => $cat])])
@elseif ($products->isEmpty())
  @include('admin.partials.empty-state', ['text' => 'لسه مفيش منتجات هنا. ابدأ بأول واحد.', 'cta' => 'زوّد منتج', 'href' => url('/admin/products/create'.($cat !== '' ? '?cat='.urlencode($cat) : ''))])
@else
<div class="ptools">
  <div class="field"><label class="sr" for="p-search">دوّر على منتج</label><input type="search" id="p-search" placeholder="دوّر باسم المنتج أو الكود" autocomplete="off"></div>
  <div class="ptools__row">
    <label class="check"><input type="checkbox" id="pick-all"><span>تحديد الكل (<bdi data-shown>{{ $products->count() }}</bdi>)</span></label>
    <label class="pfilter">الخصم <select id="p-discount">@foreach (['' => 'الكل', 'on' => 'عليها خصم', 'off' => 'من غير خصم'] as $key => $label)<option value="{{ $to(['cat' => $cat, 'discount' => $key, 'need' => $need]) }}" @selected($discount === $key)>{{ $label }}</option>@endforeach</select></label>
  </div>
</div>
<p class="empty" data-no-match hidden>مفيش منتج بالاسم ده.</p>
<div class="pgrid">
@foreach ($products as $p)
  @php $imgs = $p->imageUrls(); $struck = $p->struckPrice(); @endphp
  <article class="pcard" data-id="{{ $p->id }}" data-find="{{ $p->name_ar.' '.$p->name_en.' '.$p->id }}" data-hidden="{{ $p->visible ? 'false' : 'true' }}">
    <label class="pick"><input type="checkbox" data-pick value="{{ $p->id }}" aria-label="حدد {{ $p->name_ar }}"></label>
    <a class="ph" href="{{ url('/admin/products/'.$p->id.'/edit') }}" aria-label="تعديل {{ $p->name_ar }}">
      @if ($imgs)<img src="{{ $imgs[0] }}" alt="" loading="lazy" width="104" height="130">@else<span>بلا صورة</span>@endif
    </a>
    <div>
      <h3><a href="{{ url('/admin/products/'.$p->id.'/edit') }}" style="text-decoration:none;color:inherit">{{ $p->name_ar }}</a></h3>
      <div class="meta" data-prices><span class="price">@if ($p->sized())يبدأ من @endif<bdi data-now>{{ number_format($p->salePrice()) }}</bdi> ج.م</span><span class="price-old" data-was @unless ($struck) hidden @endunless><bdi>{{ $struck ? number_format($struck) : '' }}</bdi></span><span class="badge badge--rose" data-off @unless ($p->discount_percent) hidden @endunless>خصم {{ $p->discount_percent }}%</span></div>
      <p class="price-base" data-base @unless ($p->discount_percent) hidden @endunless>السعر الأساسي {{ number_format($p->fromSize()?->price ?? $p->price) }} ج.م</p>
      <div class="meta" style="margin-top:6px">
        <span class="badge {{ $p->visible ? 'badge--success' : 'badge--muted' }}" data-state="visible">{{ $p->visible ? 'ظاهر' : 'مخفي' }}</span>
        @if ($p->sized())<span class="badge badge--lilac">{{ \App\Reports\Words::sizes($p->sizes->count()) }}</span>@endif
        @if ($p->best)<span class="badge badge--cream" data-state="best">الأكثر طلبًا</span>@endif
        @if ($p->is_new)<span class="badge badge--cream" data-state="is_new">جديد</span>@endif
        @unless ($imgs)<span class="badge badge--error">من غير صورة</span>@endunless
        <span>{{ $p->category?->name_ar }}</span>
      </div>
    </div>
    <div class="acts">
      <button type="button" class="btn btn--sm" data-toggle="visible" data-url="{{ url('/admin/products/'.$p->id.'/toggle') }}">{{ $p->visible ? 'اخفيه' : 'اظهره' }}</button>
      <button type="button" class="btn btn--sm" data-toggle="best" data-url="{{ url('/admin/products/'.$p->id.'/toggle') }}">{{ $p->best ? 'شيله من الأكثر طلبًا' : 'خليه الأكثر طلبًا' }}</button>
      <button type="button" class="btn btn--sm" data-toggle="is_new" data-url="{{ url('/admin/products/'.$p->id.'/toggle') }}">{{ $p->is_new ? 'شيله من وصل جديد' : 'حطه في وصل جديد' }}</button>
      <a class="btn btn--sm" href="{{ url('/admin/products/'.$p->id.'/edit') }}">تعديل</a>
    </div>
  </article>
@endforeach
</div>
<div class="pbar" data-bar hidden><strong data-bar-count role="status"></strong><span><button type="button" class="btn btn--primary btn--sm" data-bar-discount>خصم</button><button type="button" class="btn btn--sm" data-bar-clear>إلغاء</button></span></div>
@endif

@if ($prices->isNotEmpty())
{{-- one window for the ticked products and for the whole shop (admin/prices.js) --}}
<dialog class="dlg" id="discount" aria-labelledby="d-title" data-url="{{ url('/admin/products/discount') }}" data-max="{{ \App\Models\Product::MAX_DISCOUNT }}">
  <form method="dialog" novalidate>
    <h2 id="d-title"></h2>
    <p class="hint" data-scope hidden></p>
    <div class="pcts" role="group" aria-label="نسب جاهزة">@foreach ([10, 15, 20, 25, 30] as $n)<button type="button" class="chip" data-pct="{{ $n }}" aria-pressed="false">{{ $n }}%</button>@endforeach</div>
    <div class="field"><label for="d-percent">نسبة تانية</label><input type="text" id="d-percent" maxlength="2" inputmode="numeric" autocomplete="off" data-number><p class="field-error" data-err role="alert" hidden></p></div>
    <div class="dlg-preview" aria-live="polite"><p class="label">قبل ← بعد</p><div data-preview></div></div>
    <p class="dlg-note" data-replaces hidden></p>
    <div class="dlg-acts">
      <button type="submit" class="btn btn--primary" data-apply>تطبيق الخصم</button>
      <button type="button" class="btn btn--danger" data-remove>شيل الخصم</button>
      <button type="button" class="btn" data-close>إلغاء</button>
    </div>
  </form>
</dialog>
<script type="application/json" id="p-prices">{!! json_encode($prices, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endif
@endsection
@push('scripts')
<script src="{{ url('admin/prices.js') }}?v={{ filemtime(public_path('admin/prices.js')) }}" defer></script>
<script>
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-toggle]');
  if (!b || !window.FA) return;
  var card = b.closest('.pcard');
  b.disabled = true;
  FA.request(b.dataset.url, { body: { field: b.dataset.toggle } }).then(function (r) {
    if (r.status === 401 || r.status === 419) { location.href = '/admin/login?next=' + encodeURIComponent(location.pathname + location.search); return; }
    if (!r.ok) {
      var m = r.data && r.data.message;
      FA.toast(r.status < 500 && m ? m : 'ماقدرناش نحفظ، النت ممكن يكون فصل', 'error');
      return;
    }
    var d = r.data;
    card.dataset.hidden = d.visible ? 'false' : 'true';
    var v = card.querySelector('[data-state="visible"]');
    v.textContent = d.visible ? 'ظاهر' : 'مخفي';
    v.className = 'badge ' + (d.visible ? 'badge--success' : 'badge--muted');
    card.querySelector('[data-toggle="visible"]').textContent = d.visible ? 'اخفيه' : 'اظهره';
    card.querySelector('[data-toggle="best"]').textContent = d.best ? 'شيله من الأكثر طلبًا' : 'خليه الأكثر طلبًا';
    var bb = card.querySelector('[data-state="best"]');
    if (d.best && !bb) {
      bb = document.createElement('span'); bb.className = 'badge badge--cream'; bb.dataset.state = 'best'; bb.textContent = 'الأكثر طلبًا';
      v.after(bb);
    } else if (!d.best && bb) bb.remove();
    card.querySelector('[data-toggle="is_new"]').textContent = d.is_new ? 'شيله من وصل جديد' : 'حطه في وصل جديد';
    var nb = card.querySelector('[data-state="is_new"]');
    if (d.is_new && !nb) {
      nb = document.createElement('span'); nb.className = 'badge badge--cream'; nb.dataset.state = 'is_new'; nb.textContent = 'جديد';
      (card.querySelector('[data-state="best"]') || v).after(nb);
    } else if (!d.is_new && nb) nb.remove();
    FA.toast(b.dataset.toggle === 'is_new' ? (d.is_new ? 'اتحط في «وصل جديد»' : 'اتشال من «وصل جديد»') : b.dataset.toggle === 'visible' ? (d.visible ? 'المنتج ظاهر دلوقتي' : 'المنتج اتخفى') : (d.best ? 'اتحط في الأكثر طلبًا' : 'اتشال من الأكثر طلبًا'));
  }).catch(function () { FA.toast('ماقدرناش نحفظ، النت ممكن يكون فصل', 'error'); })
    .then(function () { b.disabled = false; });
});
</script>
@endpush
