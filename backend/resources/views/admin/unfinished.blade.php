@extends('admin.layout')
@section('title', 'ما كمّلوش')
@section('content')
@php
    use App\Http\Controllers\Admin\UnfinishedController;
    use App\Models\UnfinishedForm;
    use App\Reports\Words;
    use App\Support\Fmt;
    use App\Support\Phone;
    $filtered = $f['q'] !== '' || $f['state'] !== '';
    $states = ['' => 'الكل'] + UnfinishedController::STATES;
@endphp
<div class="page-head">
  <div><h1>ما كمّلوش</h1><p class="lede">ناس كتبت بياناتها في الطلب أو الحساب الجديد وما كمّلتش من نص ساعة أو أكتر. أول ما الواحد يطلب أو يعمل حساب بيتشال من هنا لوحده، وبعد {{ Fmt::num(UnfinishedForm::KEEP_DAYS) }} يوم بياناته بتتمسح.</p></div>
  <div class="actions">@include('admin.partials.report-panel', ['action' => '/admin/reports/unfinished', 'title' => 'تقرير «ما كمّلوش»', 'filters' => $f, 'lines' => $lines, 'period' => false])</div>
</div>

<nav class="chips" aria-label="الحالة">
  @foreach ($states as $key => $label)
    <a class="chip" href="{{ url('/admin/unfinished').(($query = http_build_query(array_filter(['state' => $key, 'q' => $f['q']]))) ? '?'.$query : '') }}" @if ($f['state'] === $key) aria-current="true" @endif>{{ $label }} ({{ Fmt::num($counts[$key]) }})</a>
  @endforeach
</nav>
<form class="card card--plain filters" method="get" action="{{ url('/admin/unfinished') }}" role="search">
  @if ($f['state'] !== '')<input type="hidden" name="state" value="{{ $f['state'] }}">@endif
  <div class="field"><label for="q">ابحث بالاسم أو التليفون أو الإيميل</label><input type="search" id="q" name="q" value="{{ $f['q'] }}" autocomplete="off"></div>
  <div class="actions"><button type="submit" class="btn btn--primary btn--sm">دوّر</button>@if ($filtered)<a class="btn btn--sm" href="{{ url('/admin/unfinished') }}">امسح الفلتر</a>@endif</div>
</form>

@if ($forms->isEmpty())
  @include('admin.partials.empty-state', ['text' => $filtered ? 'مفيش حد بالبحث أو الفلتر ده.' : 'مفيش حد وقف في النص. اللي يكتب بياناته ومايكمّلش هيظهر هنا بعد نص ساعة.'])
@else
<div class="list">
@foreach ($forms as $u)
  <article class="card unf @if ($u->contacted_at) is-done @endif">
    <div class="unf__top"><strong class="ocard__name">{{ $u->name ?: 'من غير اسم' }}</strong><time class="muted" datetime="{{ $u->typed_at->toIso8601String() }}">{{ Fmt::ago($u->typed_at) }}</time>@if ($u->contacted_at)<span class="badge badge--success">اتكلمنا معاه</span>@endif</div>
    <p class="ocard__meta">@if ($u->phone)<bdi class="code">{{ $u->phone }}</bdi>@endif @if ($u->phone && $u->email) · @endif @if ($u->email)<bdi class="code">{{ $u->email }}</bdi>@endif @if ($u->governorate) · {{ $u->governorate }}@endif</p>
    <p>وقف عند: <b>{{ $u->stageLabel() }}</b>@if ($u->pieces()) · {{ Fmt::digits(Words::pieces($u->pieces())) }} في الشنطة@endif</p>
    @if ($u->items)
      <details class="unf__items"><summary>اللي كان في الشنطة</summary>
        <ul>@foreach ($u->items as $i)<li>{{ $i['name'] }}@if ($i['colors'] ?? null) ({{ $i['colors'] }})@endif × {{ Fmt::num($i['qty']) }}</li>@endforeach</ul>
      </details>
    @endif
    <div class="unf__acts">
      @if ($u->phone)
        <a class="btn btn--sm btn--primary" href="https://wa.me/{{ Phone::whatsapp($u->phone) }}" target="_blank" rel="noopener">كلّمه واتساب</a>
        <a class="btn btn--sm" href="tel:{{ $u->phone }}">اتصل</a>
      @endif
      @if ($u->email)<a class="btn btn--sm" href="mailto:{{ $u->email }}">ابعت ميل</a>@endif
      <form method="post" action="{{ url('/admin/unfinished/'.$u->id) }}" data-ajax>@csrf @method('PUT')
        <input type="hidden" name="contacted" value="{{ $u->contacted_at ? 0 : 1 }}">
        <button type="submit" class="btn btn--sm">{{ $u->contacted_at ? 'رجّعه «لسه»' : 'اتكلمنا معاه ✓' }}</button>
      </form>
      <form method="post" action="{{ url('/admin/unfinished/'.$u->id) }}" data-ajax>@csrf @method('DELETE')
        <button type="submit" class="linkish unf__del" data-confirm="تمسح بيانات {{ $u->who() }}؟ هتتمسح خالص من هنا، ومينفعش التراجع.">امسح</button>
      </form>
    </div>
  </article>
@endforeach
</div>
@if ($forms->hasPages())
  <nav class="pager" aria-label="الصفحات">
    @if ($forms->previousPageUrl())<a class="btn btn--sm" href="{{ $forms->previousPageUrl() }}" rel="prev">السابق</a>@endif
    <span class="muted">صفحة {{ Fmt::num($forms->currentPage()) }} من {{ Fmt::num($forms->lastPage()) }}</span>
    @if ($forms->nextPageUrl())<a class="btn btn--sm" href="{{ $forms->nextPageUrl() }}" rel="next">التالي</a>@endif
  </nav>
@endif
@endif
@endsection
