@extends('admin.layout')
@section('title', 'الميلات')
@section('content')
@php
    use App\Mail\ShopMails;
    use App\Support\Fmt;
    [$customer, $admin] = collect(ShopMails::MAILS)->partition(fn ($m, $k) => ! ShopMails::forAdmin($k));
    $groups = ['للعميل' => $customer, 'ليك إنت' => $admin];
    $states = \App\Models\MailLog::STATES;
@endphp
<div class="page-head"><div><h1>الميلات</h1><p class="lede">الميلات اللي المتجر بيبعتها لوحده: شغّل اللي عايزه واقفل الباقي.</p></div><div class="actions">@include('admin.partials.report-panel', ['action' => '/admin/data/mails', 'title' => 'تقرير الميلات', 'class' => 'btn--sm'])<a class="btn btn--sm" href="{{ url('/admin/more') }}">رجوع</a></div></div>

@if (! $real)
  <div class="mail-health mail-health--off" role="status"><strong>الميل لسه مش متظبط على السيرفر</strong><p>أي ميل هنا بيتكتب في اللوج بس و<b>مابيوصلش لحد</b>. الخطوات في <bdi class="code">docs/REPORTS-AND-MAIL.md</bdi>.</p></div>
@elseif ($fake)
  <div class="mail-health mail-health--off" role="status"><strong>عنوان المرسل مش مظبوط</strong><p>السيرفر بيبعت، بس <bdi class="code">MAIL_FROM_ADDRESS</bdi> لسه مش عنوان المحل، فالميلات هتترفض أو تروح Spam.</p></div>
@else
  <div class="mail-health" role="status"><strong>الميل شغّال</strong><p>بيتبعت باسم «{{ config('brand.name') }}» من <bdi class="code">{{ $from }}</bdi>@if ($failed). <b class="late">فيه {{ $failed }} ماوصلوش في آخر أسبوع، <a href="{{ url('/admin/mails?log=failed#h-log') }}">شوفهم</a>.</b>@else.@endif</p></div>
@endif

<form method="post" action="{{ url('/admin/mails') }}" data-ajax class="card">
  @csrf @method('PUT')
  <div class="row row--2">
    <div class="field"><label for="alerts_to">إيميل التنبيهات</label><input type="email" id="alerts_to" name="alerts_to" value="{{ old('alerts_to', $saved['alerts_to'] ?? '') }}" dir="ltr" inputmode="email" maxlength="190" autocomplete="off" placeholder="{{ $owner }}"><p class="hint">تنبيهاتك إنت بتوصل عليه. فاضي = إيميل أول حساب في اللوحة.</p>@error('alerts_to')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
    <div class="field"><label for="reply_to">الرد بيروح على (اختياري)</label><input type="email" id="reply_to" name="reply_to" value="{{ old('reply_to', $saved['reply_to'] ?? '') }}" dir="ltr" inputmode="email" maxlength="190" autocomplete="off"><p class="hint">لو عميل رد على ميل. فاضي = الميل بيقوله يكلمك واتساب.</p>@error('reply_to')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
  </div>
  <button type="submit" class="btn btn--primary btn--sm">احفظ العناوين</button>
</form>

@foreach ($groups as $title => $mails)
<section class="section mail-group" aria-label="{{ $title }}">
  <h2>{{ $title }}</h2>
  @if ($mails->first()['admin'] ?? false)<p class="hint">كله بيظهر في الجرس فوق. اختار إيه يوصلك بميل كمان على «إيميل التنبيهات».</p>@endif
  <div class="mail-list">
  @foreach ($mails as $key => $m)
    <article class="card card--plain mail" data-mail="{{ $key }}">
      @if (ShopMails::monthly($key))
      <p style="margin:0"><strong>{{ $m['label'] }}</strong> <span class="badge badge--{{ ShopMails::isOn($key) ? 'success' : 'muted' }}">{{ ShopMails::isOn($key) ? 'شغّال' : 'مقفول' }}</span></p>
      @else
      <label class="switch"><input type="checkbox" role="switch" data-mail-switch data-url="{{ url('/admin/mails/'.$key) }}" @checked(ShopMails::isOn($key))><i aria-hidden="true"></i><strong>{{ $m['label'] }}</strong>@if (ShopMails::forAdmin($key))<small class="mail__to" data-on="ميل وجرس" data-off="جرس بس"></small>@endif</label>
      @endif
      <p>{{ $m['when'] }}</p>
      <div class="mail__acts">
        <button type="button" class="btn btn--sm" data-mail-preview="{{ url('/admin/mails/'.$key.'/preview') }}" data-title="{{ $m['label'] }}">معاينة</button>
        <button type="button" class="btn btn--sm" data-mail-test="{{ url('/admin/mails/'.$key.'/test') }}">ابعت تجربة</button>
        @if (ShopMails::monthly($key))<a class="btn btn--sm" href="{{ url('/admin/monthly#mail') }}">تشغيله وميعاده</a>@endif
      </div>
    </article>
  @endforeach
  </div>
</section>
@endforeach
<p class="hint mail-group">«ابعت تجربة» بتروح على إيميلك إنت بس: <bdi class="code">{{ auth()->user()->email }}</bdi>. وكل طلب بياخد كل ميل مرة واحدة حتى لو حالته اتغيّرت كذا مرة.</p>

<section class="section mail-group" aria-labelledby="h-log">
  <div class="between"><h2 id="h-log">{{ $stuck ? 'ميلات ماوصلتش في آخر 7 أيام' : 'آخر 30 ميل' }}</h2>@if ($stuck)<a class="btn btn--sm" href="{{ url('/admin/mails') }}#h-log">كل الميلات</a>@endif</div>
  @if ($logs->isEmpty())
    <p class="muted">{{ $stuck ? 'مفيش ميلات واقفة.' : 'لسه مفيش ميلات اتبعتت.' }}</p>
  @else
    <ul class="plain mail-log">
      @foreach ($logs as $l)
        <li><span class="badge badge--{{ $states[$l->status][0] ?? 'muted' }}">{{ $states[$l->status][1] ?? $l->status }}</span>
          <span><strong>{{ ShopMails::MAILS[$l->key]['label'] ?? $l->key }}</strong>@if ($l->test) (تجربة)@elseif ($l->order_id) · <a href="{{ url('/admin/orders/'.$l->order_id) }}">الطلب</a>@endif
          @if ($l->error)<small class="late">{{ $l->error }}</small>@elseif ($l->status === 'logged')<small>الميل مش متظبط على السيرفر</small>@endif</span>
          <bdi dir="ltr" class="mail-log__to">{{ $l->recipient }}</bdi>
          <time datetime="{{ $l->created_at->toIso8601String() }}">{{ Fmt::date($l->created_at) }} · {{ Fmt::digits($l->created_at->format('H:i')) }}</time></li>
      @endforeach
    </ul>
    <p class="hint">السجل بيتمسح لوحده بعد 90 يوم، والعناوين مش بتتكتب فيه كاملة.</p>
  @endif
</section>

<dialog class="dlg dlg--mail" id="mail-preview" aria-labelledby="mp-title">
  <div class="between"><h2 id="mp-title"></h2><button type="button" class="btn btn--sm" data-close>اقفل</button></div>
  <p class="hint">ده مثال تجريبي بالشكل الحقيقي اللي بيوصل.</p>
  <iframe sandbox title="معاينة الميل" data-frame></iframe>
</dialog>
@endsection
@push('scripts')
<script src="{{ url('admin/mails.js') }}?v={{ filemtime(public_path('admin/mails.js')) }}" defer></script>
@endpush
