@extends('admin.layout')
@section('title', 'الأرباح')
@section('content')
@php
    use App\Reports\Kit\Column;
    use App\Reports\Period;
    use App\Reports\ProfitFigures;
    use App\Reports\Words;
    use App\Support\Fmt;
    $num = fn ($v) => ($v < 0 ? '−' : '').Fmt::num(abs($v));
    $money = fn ($v) => $v === null ? '—' : $num($v).' ج.م';
    $show = fn ($v, $type) => $v === null ? '—' : match ($type) { Column::MONEY => $money($v), Column::PERCENT => Fmt::digits((string) $v).'٪', default => $num($v) };
    $points = $report->chart['points'];
    $top = max(1, max(array_map(fn ($p) => abs($p['value']), $points)));
    $every = (int) max(1, ceil(count($points) / 8));
    $sub = fn ($row) => Fmt::digits(Words::pieces($row['pieces'])).' · مبيعات '.Fmt::num($row['revenue']).($row['discount'] ? ' · خصم '.Fmt::num($row['discount']) : '').' · تكلفة '.Fmt::num($row['cost']);
@endphp
<div class="page-head"><div><h1>الأرباح</h1><p class="lede">{{ Fmt::digits($period->label()) }}</p></div><div class="actions"><a class="btn btn--sm" href="{{ url('/admin/more') }}">رجوع</a></div></div>

<form method="get" action="{{ url('/admin/profit') }}" class="card card--plain profit-form" data-report-form>
  @include('admin.partials.period-fields', ['period' => $period])
  @include('admin.partials.paper-field')
  <p class="form-error" data-report-error role="alert" @unless ($error) hidden @endunless>{{ $error }}</p>
  <div class="actions">
    <button type="submit" class="btn btn--primary btn--sm">اعرض</button>
    <button type="submit" class="btn btn--sm" formaction="{{ url('/admin/reports/profit') }}" name="format" value="pdf">PDF</button>
    <button type="submit" class="btn btn--sm" formaction="{{ url('/admin/reports/profit') }}" name="format" value="xlsx">Excel</button>
  </div>
  <p class="hint" data-report-wait role="status" hidden>بنجهّز الملف، وهينزل لوحده كمان ثواني.</p>
</form>

@if ($f->totals['orders'] === 0)
  @include('admin.partials.empty-state', ['text' => 'مفيش مبيعات في الفترة دي. اختار فترة تانية.'])
@else
@if ($f->totals['missing'])
  <div class="mail-health mail-health--off stack" role="status">
    <p><strong>{{ Fmt::digits(Words::pieces($f->totals['missing'])) }} من غير تكلفة، فمش داخلة في الربح.</strong> {{ $hasCosts ? 'اكتب تكلفة المنتج، أو تكلفة البند من صفحة الطلب.' : 'اكتب تكلفة كل منتج، والأرباح هتتحسب لوحدها من أول طلب بعدها.' }}</p>
    <a class="btn btn--sm" href="{{ url('/admin/costs') }}">اكتب التكلفة</a>
    @if ($fillable)
      <form method="post" action="{{ url('/admin/profit/costs') }}">@csrf
        <button type="submit" class="btn btn--sm" data-confirm="هتتحط تكلفة المنتج النهارده على القطع القديمة اللي مالهاش تكلفة. القطع اللي ليها تكلفة مش هتتغيّر. تكمّل؟">احسب {{ Fmt::digits(Words::pieces($fillable)) }} قديمة بتكلفة النهارده</button>
      </form>
    @endif
  </div>
@endif

<div class="tiles tiles--three">
  @foreach ($report->figures as $x)
    <div class="tile"><span class="tile__label">{{ $x['label'] }}</span><strong class="tile__value {{ ($x['tone'] ?? '') === 'bad' ? 'late' : '' }}">{{ $show($x['value'], $x['type']) }}</strong><small>{{ Fmt::digits($x['hint'] ?? '') }}</small></div>
  @endforeach
</div>

@if ($f->totals['pieces'] && count($points) > 1)
<section class="card card--plain" aria-labelledby="h-chart">
  <h2 id="h-chart">{{ $report->chart['title'] }}</h2>
  <div class="bars" aria-hidden="true">
    @foreach ($points as $i => $p)
      <div title="{{ $p['label'] }}: {{ $money($p['value']) }}"><i class="{{ $p['value'] < 0 ? 'neg' : '' }}" style="height:{{ round(abs($p['value']) / $top * 100, 1) }}%"></i>@if ($i % $every === 0)<span>{{ Fmt::digits($p['label']) }}</span>@endif</div>
    @endforeach
  </div>
  <p class="hint">أعلى عمود {{ $money((int) $top) }}.</p>
</section>
@endif

@if ($f->products)
<section class="card card--plain" aria-labelledby="h-prod">
  <h2 id="h-prod">ربح كل منتج</h2>
  <ul class="plain plist">
    @foreach ($f->products as $row)
      <li><span>@if ($row['id'])<a href="{{ url('/admin/products/'.$row['id'].'/edit') }}">{{ $row['name'] }}</a>@else<b>{{ $row['name'] }}</b>@endif<small>{{ $sub($row) }}</small></span>
        <span class="plist__end"><strong class="{{ ProfitFigures::profit($row) < 0 ? 'late' : '' }}">{{ $money(ProfitFigures::profit($row)) }}</strong>@if (($m = ProfitFigures::margin($row)) !== null)<small>هامش {{ Fmt::digits((string) $m) }}٪</small>@endif</span></li>
    @endforeach
  </ul>
</section>
@endif

@if ($f->missing)
<section class="card card--plain" aria-labelledby="h-miss">
  <h2 id="h-miss">قطع من غير تكلفة</h2>
  <ul class="plain plist">
    @foreach ($f->missing as $row)
      <li><span>@if ($row['id'])<a href="{{ url('/admin/products/'.$row['id'].'/edit') }}">{{ $row['name'] }}</a>@else<b>{{ $row['name'] }}</b>@endif<small>{{ Fmt::digits(Words::pieces($row['pieces'])) }}</small></span>
        <span class="plist__end"><strong>{{ $money($row['revenue']) }}</strong><small>مبيعات</small></span></li>
    @endforeach
  </ul>
</section>
@endif

@if ($f->totals['pieces'])
<details class="card card--plain">
  <summary><h2 class="fold">{{ $report->sections[0]->title }}</h2></summary>
  <ul class="plain plist">
    @foreach (array_reverse($f->buckets, true) as $key => $row)
      <li><span><b>{{ Fmt::digits(Period::bucketLabel($key)) }}</b><small>{{ Fmt::digits(Words::orders($row['orders'])) }}@if ($row['pieces']) · {{ $sub($row) }}@endif</small></span>
        <span class="plist__end"><strong class="{{ ProfitFigures::profit($row) < 0 ? 'late' : '' }}">{{ $money(ProfitFigures::profit($row)) }}</strong></span></li>
    @endforeach
  </ul>
</details>
@endif
@endif

<div class="profit-notes">
  @foreach ($report->notes as $note)<p class="hint">• {{ Fmt::digits(str_replace(',', '٬', $note)) }}</p>@endforeach
</div>
@endsection
@push('scripts')
<script src="{{ url('admin/paper.js') }}?v={{ filemtime(public_path('admin/paper.js')) }}" defer></script>
<script src="{{ url('admin/report.js') }}?v={{ filemtime(public_path('admin/report.js')) }}" defer></script>
@endpush
