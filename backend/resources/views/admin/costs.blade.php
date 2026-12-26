@extends('admin.layout')
@section('title', 'اكتب التكلفة')
@section('content')
@php
    use App\Reports\Words;
    use App\Support\Fmt;
    $filtered = $f['q'] !== '' || $f['cat'] !== '';
    $to = fn (array $q) => url('/admin/costs').(($q = http_build_query(array_filter($q))) !== '' ? '?'.$q : '');
@endphp
<div class="page-head">
  <div><h1>اكتب التكلفة</h1><p class="lede">@if ($total){{ Fmt::digits(Words::products($total)) }} {{ $f['hidden'] !== '' ? 'مخفي ' : '' }}من غير تكلفة. الرقم ليك إنت بس، ومابيظهرش في المتجر.@else{{ $f['hidden'] !== '' ? 'المنتجات المخفية' : 'المنتجات الظاهرة' }} كلها ليها تكلفة.@endif</p></div>
  <div class="actions"><a class="btn btn--sm" href="{{ $f['hidden'] !== '' ? url('/admin/costs') : url('/admin') }}">رجوع</a></div>
</div>

@if ($oldPieces)
  <div class="mail-health mail-health--off stack" role="status"><p><strong>{{ Fmt::digits(Words::pieces($oldPieces)) }} في طلبات قديمة لسه من غير تكلفة،</strong> وتكلفة منتجاتها بقت معروفة. احسبها بضغطة من صفحة الأرباح.</p><a class="btn btn--sm" href="{{ url('/admin/profit') }}">افتح الأرباح</a></div>
@endif

@if ($total)
<form class="card card--plain filters cost-filters" method="get" action="{{ url('/admin/costs') }}" role="search">
  @if ($f['hidden'] !== '')<input type="hidden" name="hidden" value="1">@endif
  <div class="field"><label class="sr" for="q">دوّر على منتج</label><input type="search" id="q" name="q" value="{{ $f['q'] }}" placeholder="دوّر باسم المنتج أو الكود" autocomplete="off"></div>
  <div class="field"><label class="sr" for="cat">الفئة</label><select id="cat" name="cat"><option value="">كل الفئات</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected($f['cat'] === $c->id)>{{ $c->name_ar }}</option>@endforeach</select></div>
  <button type="submit" class="btn btn--sm">دوّر</button>
  @if ($filtered)<a class="btn btn--sm" href="{{ $to(['hidden' => $f['hidden']]) }}">امسح</a>@endif
</form>
@endif

@if ($products->isEmpty())
  @if ($filtered && $total)
    @include('admin.partials.empty-state', ['text' => 'مفيش منتجات من غير تكلفة بالبحث ده.', 'cta' => 'امسح البحث', 'href' => $to(['hidden' => $f['hidden']])])
  @else
    @include('admin.partials.empty-state', ['text' => 'تمام، مفيش منتجات ناقصها تكلفة.', 'cta' => 'افتح الأرباح', 'href' => url('/admin/profit')])
  @endif
@else
<form method="post" action="{{ url('/admin/costs') }}" data-costs>
  @csrf @method('PUT')
  @foreach (array_filter($f + ['page' => $products->currentPage()]) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
  <div class="cost-bulk" data-bulk hidden>
    <label class="check"><input type="checkbox" data-pick-all><span>تحديد الكل (<bdi>{{ Fmt::num($products->count()) }}</bdi>)</span></label>
    <label class="cost-bulk__value"><span>نفس التكلفة لكل المحدد</span><input type="text" inputmode="numeric" maxlength="6" autocomplete="off" data-number data-same aria-label="نفس التكلفة لكل المحدد"></label>
    <button type="button" class="btn btn--sm" data-same-go>حطّها</button>
  </div>
  <ul class="plain costs">
  @foreach ($products as $p)
    @php $img = $p->imageUrls()[0] ?? null; $bad = $errors->first('costs.'.$p->id); @endphp
    <li class="cost" data-cost data-price="{{ $p->salePrice() }}">
      <label class="cost__pick" data-js hidden><input type="checkbox" data-pick aria-label="حدد {{ $p->name_ar }}"></label>
      <span class="ph">@if ($img)<img src="{{ $img }}" alt="" loading="lazy" width="56" height="70">@endif</span>
      <span class="cost__name"><b>{{ $p->name_ar }}</b><small>{{ $p->category?->name_ar }} · {{ $p->sized() ? 'مقاسات، من' : 'بيتباع بـ' }} {{ Fmt::money($p->salePrice()) }}</small></span>
      <span class="cost__field"><label for="c-{{ $p->id }}" class="sr">تكلفة {{ $p->name_ar }}</label><input type="text" id="c-{{ $p->id }}" name="costs[{{ $p->id }}]" value="{{ old('costs.'.$p->id) }}" inputmode="numeric" maxlength="6" autocomplete="off" placeholder="التكلفة" data-number data-cost-input @if ($bad) aria-invalid="true" @endif></span>
      <span class="cost__margin" data-margin aria-live="polite"></span>
      @if ($bad)<p class="field-error" role="alert">{{ $bad }}</p>@endif
    </li>
  @endforeach
  </ul>
  <div class="cost-save"><button type="submit" class="btn btn--primary">احفظ</button><span class="muted" data-typed role="status">اللي هتسيبه فاضي هيفضل زي ما هو.</span></div>
</form>
@if ($products->hasPages())
  <nav class="pager" aria-label="الصفحات">
    @if ($products->previousPageUrl())<a class="btn btn--sm" href="{{ $products->previousPageUrl() }}" rel="prev">السابق</a>@endif
    <span class="muted">صفحة {{ Fmt::num($products->currentPage()) }} من {{ Fmt::num($products->lastPage()) }}</span>
    @if ($products->nextPageUrl())<a class="btn btn--sm" href="{{ $products->nextPageUrl() }}" rel="next">التالي</a>@endif
  </nav>
@endif
@endif
@if ($hiddenCount)<p class="section-gap muted">وفيه {{ Fmt::digits(Words::products($hiddenCount)) }} مخفي من غير تكلفة. <a href="{{ url('/admin/costs?hidden=1') }}">اكتب تكلفتهم</a></p>@endif
@endsection
@push('scripts')
<script src="{{ url('admin/prices.js') }}?v={{ filemtime(public_path('admin/prices.js')) }}" defer></script>
<script src="{{ url('admin/costs.js') }}?v={{ filemtime(public_path('admin/costs.js')) }}" defer></script>
@endpush
