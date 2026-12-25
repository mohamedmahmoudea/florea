@extends('admin.layout')
@section('title', 'الطلبات')
@section('content')
@php
    use App\Enums\OrderSource;
    use App\Enums\OrderStatus;
    use App\Support\Fmt;
    $chip = \App\Support\OrderFilters::DUE + ['pending' => 'السعر '.\App\Support\OrderFilters::PRICE_PENDING, 'today' => 'اتعملت النهارده', 'month' => 'مبيعات الشهر'];
    $keep = array_filter(['due' => $f['due'], 'price' => $f['price'], 'created' => $f['created']]);
    $filtered = $f['q'] !== '' || $f['status'] !== '' || $f['source'] !== '' || $keep;
@endphp
<div class="page-head">
  <div><h1>الطلبات</h1><p class="lede">{{ Fmt::num($orders->total()) }} طلب{{ $filtered ? ' بالشروط دي' : '' }}</p></div>
  <div class="actions">@if ($hasAny)@include('admin.partials.report-panel', ['action' => '/admin/reports/orders', 'title' => 'تقرير الطلبات',
    'filters' => Arr::only($f, ['q', 'status', 'source', 'due', 'price']), 'lines' => \App\Reports\OrdersReport::filterLines($f), 'period' => $f['created'] ?: null])@endif<a class="btn" href="{{ url('/admin/orders/deleted') }}">المحذوفة</a><a class="btn btn--primary" href="{{ url('/admin/orders/create') }}">+ سجّل طلب</a></div>
</div>

<form class="card card--plain filters" method="get" action="{{ url('/admin/orders') }}" role="search">
  @foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
  <div class="field">
    <label for="q">ابحث بالكود أو الاسم أو التليفون</label>
    <input type="search" id="q" name="q" value="{{ $f['q'] }}" placeholder="اكتب الكود أو الاسم أو التليفون" autocomplete="off">
  </div>
  <details class="more-filters" @if ($f['status'] !== '' || $f['source'] !== '' || $f['sort'] === 'new') open @endif>
  <summary>فلتر وترتيب</summary>
  <div class="row row--3">
    <div class="field"><label for="status">الحالة</label>
      <select id="status" name="status"><option value="">كل الحالات</option>@foreach (OrderStatus::cases() as $s)<option value="{{ $s->value }}" @selected($f['status'] === $s->value)>{{ $s->label() }}</option>@endforeach</select></div>
    <div class="field"><label for="source">المصدر</label>
      <select id="source" name="source"><option value="">كل المصادر</option>@foreach (OrderSource::cases() as $s)<option value="{{ $s->value }}" @selected($f['source'] === $s->value)>{{ $s->label() }}</option>@endforeach</select></div>
    <div class="field"><label for="sort">الترتيب</label>
      <select id="sort" name="sort"><option value="due" @selected($f['sort'] === 'due')>بتاريخ التسليم</option><option value="new" @selected($f['sort'] === 'new')>الأحدث</option></select></div>
  </div>
  </details>
  <div class="actions"><button type="submit" class="btn btn--primary btn--sm">دوّر</button>@if ($filtered)<a class="btn btn--sm" href="{{ url('/admin/orders') }}">امسح الفلتر</a>@endif</div>
</form>

@if ($keep)
  <p class="active-filters">@foreach ($keep as $k => $v)<span class="badge badge--lilac">{{ $chip[$v] ?? $v }}</span>@endforeach</p>
@endif

@if ($orders->isEmpty())
  @if ($hasAny)
    @include('admin.partials.empty-state', ['text' => 'مفيش طلبات بالشروط دي. جرّب تغيّر البحث أو الفلتر.', 'cta' => 'امسح الفلتر', 'href' => url('/admin/orders')])
  @else
    @include('admin.partials.empty-state', ['text' => 'لسه مفيش طلبات. أول طلب هيظهر هنا أول ما يوصل، أو سجّله بإيدك.', 'cta' => 'سجّل طلب جه على واتساب', 'href' => url('/admin/orders/create')])
  @endif
@else
<div class="list" data-orders>
@foreach ($orders as $o)
  <a class="card ocard" href="{{ url('/admin/orders/'.$o->id) }}">
    <div class="ocard__top">
      <span class="code">{{ $o->code }}</span>
      @include('admin.partials.status-badge', ['status' => $o->status])
      @if ($o->rush)<span class="badge badge--error">مستعجل</span>@endif
    </div>
    <strong class="ocard__name">{{ $o->customer_name }}</strong>
    <span class="ocard__meta">يتسلّم {{ Fmt::date($o->due_date) }} · {{ $o->source->label() }}</span>
    <span class="ocard__money">
      @if ($o->price_pending)<span class="badge badge--cream">السعر لسه هيتحدد</span>
      @elseif ($o->balance() > 0)الباقي <strong>{{ Fmt::money($o->balance()) }}</strong>
      @else<span class="muted">مدفوع بالكامل</span>@endif
    </span>
  </a>
@endforeach
</div>
@if ($orders->hasPages())
  <nav class="pager" aria-label="الصفحات">
    @if ($orders->previousPageUrl())<a class="btn btn--sm" href="{{ $orders->previousPageUrl() }}" rel="prev">السابق</a>@endif
    <span class="muted">صفحة {{ Fmt::num($orders->currentPage()) }} من {{ Fmt::num($orders->lastPage()) }}</span>
    @if ($orders->nextPageUrl())<a class="btn btn--sm" href="{{ $orders->nextPageUrl() }}" rel="next">التالي</a>@endif
  </nav>
@endif
@endif
@endsection
