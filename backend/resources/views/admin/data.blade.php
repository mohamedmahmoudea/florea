@extends('admin.layout')
@section('title', 'البيانات والتقارير')
@section('content')
@php
    use App\Reports\Datasets;
    use App\Support\Fmt;
@endphp
<div class="page-head"><div><h1>البيانات والتقارير</h1><p class="lede">اختار الفترة، ونزّل أي جدول PDF أو Excel.</p></div><div class="actions"><a class="btn btn--sm" href="{{ url('/admin/more') }}">رجوع</a></div></div>

<form method="get" action="{{ url('/admin/data') }}" data-report-form data-period-reload>
  <section class="card card--plain profit-form" aria-label="الفترة">
    @include('admin.partials.period-fields', ['period' => $period, 'all' => true])
    <p class="form-error" data-report-error role="alert" @unless ($error) hidden @endunless>{{ $error }}</p>
    @include('admin.partials.paper-field')
    <noscript><button type="submit" class="btn btn--sm">اعرض</button></noscript>
    <div class="data-all">
      <button type="submit" class="btn btn--primary" formaction="{{ url('/admin/data/all') }}" name="format" value="xlsx"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11M7 11l5 5 5-5"/><path d="M5 20h14"/></svg>نزّل كل البيانات (Excel)</button>
      <p class="hint">ملف واحد فيه كل الجداول اللي تحت، كل جدول في ورقة، للفترة اللي اخترتها.</p>
    </div>
    <p class="hint" data-report-wait role="status" hidden>بنجهّز الملف، وهينزل لوحده كمان ثواني.</p>
  </section>

  @foreach (Datasets::GROUPS as $group => $title)
  <section class="card card--plain" aria-labelledby="h-{{ $group }}">
    <h2 id="h-{{ $group }}">{{ $title }}</h2>
    <ul class="plain plist dsets">
      @foreach ($groups[$group] as $d)
        <li><span><b>{{ $d['label'] }}</b><small>{{ $d['about'] }}</small><small class="dset__n">{{ Fmt::digits(Datasets::counted($d['key'], $d['count'])) }}@unless (Datasets::byPeriod($d['key'])) · كل البيانات الحالية@endunless</small></span>
          <span class="dset__acts">
            <button type="submit" class="btn btn--sm" formaction="{{ url('/admin/data/'.$d['key']) }}" name="format" value="pdf" aria-label="{{ $d['label'] }} PDF">PDF</button>
            <button type="submit" class="btn btn--sm" formaction="{{ url('/admin/data/'.$d['key']) }}" name="format" value="xlsx" aria-label="{{ $d['label'] }} Excel">Excel</button>
          </span></li>
      @endforeach
    </ul>
  </section>
  @endforeach
</form>
<p class="hint section-gap">الملفات فيها أسماء العملاء وتليفوناتهم وتكلفة منتجاتك، فخليها معاك إنت.</p>
@endsection
@push('scripts')
<script src="{{ url('admin/paper.js') }}?v={{ filemtime(public_path('admin/paper.js')) }}" defer></script>
<script src="{{ url('admin/report.js') }}?v={{ filemtime(public_path('admin/report.js')) }}" defer></script>
@endpush
