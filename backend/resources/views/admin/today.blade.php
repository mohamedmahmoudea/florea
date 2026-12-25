@extends('admin.layout')
@section('title', 'النهارده')
@section('content')
@php
    use App\Support\Fmt;
    $tiles = [
        ['طلبات جديدة', Fmt::num($cards['new_today']), 'اتعملت النهارده', url('/admin/orders?created=today')],
        ['لازم يخلصوا الأسبوع ده', Fmt::num($cards['due_week']), 'والمتأخر داخل فيهم', url('/admin/orders?due=week')],
        ['جاهزين', Fmt::num($cards['ready']), 'مستنيين يتشحنوا', url('/admin/orders?status=ready')],
        ['مبيعات الشهر', Fmt::money($cards['month_sales']), 'من غير الملغي والمرتجع واللي سعره لسه هيتحدد', url('/admin/orders?created=month')],
    ];
@endphp
<div class="page-head">
  <div><h1>النهارده</h1><p class="lede">{{ Fmt::date(\App\Support\Today::date()) }}</p></div>
  <div class="actions"><a class="btn btn--primary" href="{{ url('/admin/orders/create') }}">+ سجّل طلب</a></div>
</div>

@include('admin.partials.attention', $attention)

@if (! $hasAny)
  @include('admin.partials.empty-state', ['text' => 'لسه مفيش طلبات. أول طلب هيظهر هنا أول ما يوصل، أو سجّل اللي جه على واتساب بإيدك.', 'cta' => 'سجّل أول طلب', 'href' => url('/admin/orders/create')])
@else
<div class="tiles">
  @foreach ($tiles as [$label, $value, $hint, $href])
    <a class="tile" href="{{ $href }}"><span class="tile__label">{{ $label }}</span><strong class="tile__value">{{ $value }}</strong><small>{{ $hint }}</small></a>
  @endforeach
</div>

<section aria-labelledby="h-up" class="section">
  <div class="between"><h2 id="h-up">اللي جاي</h2><a class="btn btn--sm" href="{{ url('/admin/orders') }}">كل الطلبات</a></div>
  @if ($upcoming->isEmpty())
    @include('admin.partials.empty-state', ['text' => 'مفيش طلبات مستنية التسليم. كله اتسلّم!', 'cta' => 'سجّل طلب', 'href' => url('/admin/orders/create')])
  @else
    <div class="list">
      @foreach ($upcoming as $o)
        <a class="card ocard" href="{{ url('/admin/orders/'.$o->id) }}">
          <div class="ocard__top"><span class="code">{{ $o->code }}</span>@include('admin.partials.status-badge', ['status' => $o->status])@if ($o->rush)<span class="badge badge--error">مستعجل</span>@endif</div>
          <strong class="ocard__name">{{ $o->customer_name }}</strong>
          <span class="ocard__meta">يتسلّم {{ Fmt::date($o->due_date) }}@if ($o->due_date->lt(\App\Support\Today::date())) · <b class="late">متأخر</b>@endif</span>
          <span class="ocard__money">@if ($o->price_pending)<span class="badge badge--cream">السعر لسه هيتحدد</span>@elseif ($o->balance() > 0)الباقي <strong>{{ Fmt::money($o->balance()) }}</strong>@else<span class="muted">مدفوع بالكامل</span>@endif</span>
        </a>
      @endforeach
    </div>
  @endif
</section>
@endif
@endsection
