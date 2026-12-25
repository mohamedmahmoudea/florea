@extends('admin.layout')
@section('title', 'الطلبات المحذوفة')
@section('content')
@php use App\Support\Fmt; @endphp
<div class="page-head">
  <div><h1>الطلبات المحذوفة</h1><p class="lede">سطر من كل طلب اتحذف، عشان الفلوس متضيعش من غير أثر. مش محسوبة في المبيعات ولا الأرباح ولا التقارير.</p></div>
  <div class="actions"><a class="btn btn--sm" href="{{ url('/admin/orders') }}">رجوع للطلبات</a></div>
</div>

@if ($orders->isEmpty())
  @include('admin.partials.empty-state', ['text' => 'مفيش طلبات محذوفة.', 'cta' => 'رجوع للطلبات', 'href' => url('/admin/orders')])
@else
<div class="list">
@foreach ($orders as $o)
  <article class="card stack">
    <div class="between"><strong><span class="code">{{ $o->code }}</span> · {{ $o->customer_name }}</strong>@include('admin.partials.status-badge', ['status' => $o->status])</div>
    <dl class="kv">
      <div><dt>التليفون</dt><dd><bdi class="code">{{ $o->phone }}</bdi></dd></div>
      <div><dt>المنتجات</dt><dd>@foreach ($o->items as $i)<div>{{ $i['name'] }} <bdi class="muted">× {{ Fmt::num((int) $i['qty']) }}</bdi></div>@endforeach</dd></div>
      <div><dt>الإجمالي</dt><dd>{{ $o->total === null ? 'السعر ماكانش اتحدد' : Fmt::money($o->total) }}</dd></div>
      <div><dt>كان داخل منه</dt><dd>{{ Fmt::money($o->paid) }}</dd></div>
      <div><dt>اتسجّل</dt><dd>{{ Fmt::date($o->ordered_at) }}</dd></div>
      <div><dt>الحذف</dt><dd>{{ implode(' · ', array_filter([$o->user?->name, Fmt::date($o->created_at), $o->reason ?: 'من غير سبب'])) }}</dd></div>
    </dl>
  </article>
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
