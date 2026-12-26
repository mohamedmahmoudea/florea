@extends('admin.layout')
@section('title', 'كود الخصم الشهري')
@section('content')
@php
    use App\Models\MonthlyMail;
    use App\Reports\Words;
    use App\Services\Monthly\MonthlyReach;
    use App\Support\Fmt;
    use App\Support\MonthlyCode;
    use Illuminate\Support\Carbon;
    $err = fn ($k) => $errors->has($k) ? '<p class="field-error" role="alert">'.e($errors->first($k)).'</p>' : '';
    // an unticked box is not sent: after a refused save every box is what was sent, not what is saved
    $tick = fn ($k, $saved) => session()->hasOldInput() ? (bool) old($k) : $saved;
    $days = fn (int $n) => Fmt::digits(Words::count($n, 'يوم واحد', 'يومين', 'أيام', 'يوم'));
    $hour = fn (int $h) => Fmt::num($h > 12 ? $h - 12 : $h).($h < 12 ? ' الصبح' : ($h === 12 ? ' الضهر' : ($h < 18 ? ' العصر' : ' بالليل')));
    $link = fn (array $q) => url('/admin/monthly').'?'.http_build_query(array_filter($q + ['month' => $month, 'kind' => $kind === 'reminder' ? null : $kind]));
    $name = MonthlyCode::label($month);
    $live = $s['enabled'] && $now['open'];
    $shown = array_filter(MonthlyReach::STATES, fn ($k) => $counts[$k] > 0 || ! in_array($k, ['missed', $month < $now['month'] ? 'waiting' : 'missed'], true), ARRAY_FILTER_USE_KEY);
@endphp
<div class="page-head"><div><h1>كود الخصم الشهري</h1><p class="lede">خصم ثابت لكل صاحب حساب، مرة واحدة في الشهر، والكود باسم الشهر وبيتجدد لوحده أول كل شهر. الشرح في <bdi class="code">docs/MONTHLY-CODE.md</bdi>.</p></div><div class="actions"><a class="btn btn--sm" href="{{ url('/admin/more') }}">رجوع</a></div></div>

<div class="mail-health @if (! $live) mail-health--off @endif" role="status">
  @if ($live)
    <strong>شغّال: <bdi class="code">{{ $now['code'] }}</bdi> بخصم {{ Fmt::money($now['amount']) }}</strong>
    <p>لحد {{ Fmt::date(Carbon::parse($now['last_day'])) }}@if ($now['min'])، على الطلبات من {{ Fmt::money($now['min']) }} وطالع@endif.</p>
  @elseif ($s['enabled'])
    <strong>واقف الشهر ده</strong><p>إنت قافل شهر {{ MonthlyCode::name($now['month']) }} من «الشهور الجاية». هيرجع لوحده أول الشهر الجاي لو مش مقفول هو كمان.</p>
  @else
    <strong>مقفول</strong><p>المتجر زي ما هو من غيره: مفيش نافذة ولا سطر في الشنطة ولا ميلات.</p>
  @endif
</div>

<form method="post" action="{{ url('/admin/monthly') }}" data-ajax class="stack mon-form">
  @csrf @method('PUT')
  <section class="card stack" aria-labelledby="g-on">
    <h2 id="g-on">التشغيل والقيمة</h2>
    <label class="check"><input type="checkbox" name="enabled" value="1" @checked($tick('enabled', $s['enabled']))><span><strong>كود الخصم الشهري شغّال</strong><br><small class="muted">شيل العلامة علشان تقفله خالص من المتجر والميلات.</small></span></label>
    <div class="row row--2">
      <div class="field"><label for="amount">قيمة الخصم (جنيه)</label><input type="number" id="amount" name="amount" value="{{ old('amount', $s['amount']) }}" min="1" max="{{ MonthlyCode::MAX_AMOUNT }}" step="1" inputmode="numeric" required><p class="hint">من قيمة المنتجات، والشحن برّه. لو غيّرتها دلوقتي هتسري على اللي لسه ما استخدمش بس.</p>{!! $err('amount') !!}</div>
      <div class="field"><label for="min_subtotal">الحد الأدنى للطلب (اختياري)</label><input type="number" id="min_subtotal" name="min_subtotal" value="{{ old('min_subtotal', $s['min_subtotal']) }}" min="0" max="{{ MonthlyCode::MAX_AMOUNT }}" step="1" inputmode="numeric"><p class="hint">فاضي = الخصم على أي طلب.</p>{!! $err('min_subtotal') !!}</div>
    </div>
  </section>

  <section class="card stack" aria-labelledby="g-months">
    <h2 id="g-months">الشهور الجاية</h2>
    <p class="hint" style="margin:0">كل شهر بياخد القيمة اللي فوق واسمه بالإنجليزي. افتح الشهر لو عايزله قيمة أو اسم خاص، أو عايز تقفله. الفاضي = زي الباقي.</p>
    <div class="mon">
    @foreach ($ahead as $t)
      @php
          $own = $s['months'][$t['month']] ?? [];
          $f = 'months.'.$t['month'];
          $n = 'months['.$t['month'].']';
          $id = 'm-'.$t['month'];
      @endphp
      <details class="mon__row" @if ($own || $errors->has($f.'.*')) open @endif>
        <summary><b>{{ MonthlyCode::label($t['month']) }}@if ($loop->first) <span class="badge badge--mauve">الشهر ده</span>@endif</b><span class="muted">@if ($t['open'])<bdi class="code">{{ $t['code'] }}</bdi> · {{ Fmt::money($t['amount']) }}@else مقفول@endif</span></summary>
        <div class="mon__fields">
          <div class="field"><label for="{{ $id }}-code">اسم الكود</label><input type="text" id="{{ $id }}-code" name="{{ $n }}[code]" value="{{ old($f.'.code', $own['code'] ?? '') }}" maxlength="20" dir="ltr" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="{{ MonthlyCode::defaultCode($t['month']) }}">{!! $err($f.'.code') !!}</div>
          <div class="field"><label for="{{ $id }}-amount">القيمة (جنيه)</label><input type="number" id="{{ $id }}-amount" name="{{ $n }}[amount]" value="{{ old($f.'.amount', $own['amount'] ?? '') }}" min="1" max="{{ MonthlyCode::MAX_AMOUNT }}" step="1" inputmode="numeric" placeholder="{{ $s['amount'] }}">{!! $err($f.'.amount') !!}</div>
          <div class="field"><label for="{{ $id }}-min">الحد الأدنى</label><input type="number" id="{{ $id }}-min" name="{{ $n }}[min_subtotal]" value="{{ old($f.'.min_subtotal', $own['min_subtotal'] ?? '') }}" min="0" max="{{ MonthlyCode::MAX_AMOUNT }}" step="1" inputmode="numeric" placeholder="{{ $s['min_subtotal'] ?: 'من غير' }}">{!! $err($f.'.min_subtotal') !!}</div>
          <label class="check"><input type="checkbox" name="{{ $n }}[off]" value="1" @checked($tick($f.'.off', ! $t['open']))><span>اقفل الشهر ده</span></label>
        </div>
      </details>
    @endforeach
    </div>
  </section>

  <section class="card stack" aria-labelledby="g-popup">
    <h2 id="g-popup">النافذة عند فتح الموقع</h2>
    <label class="check"><input type="checkbox" name="popup[on]" value="1" @checked($tick('popup.on', $s['popup']['on']))><span><strong>النافذة شغّالة</strong><br><small class="muted">للزائر: «سجّل واحصل على خصم كل شهر». ولو نافذة العروض عليها الدور في نفس الزيارة، دي الأول والعروض تستنى الزيارة الجاية.</small></span></label>
    <label class="check"><input type="checkbox" name="popup[members]" value="1" @checked($tick('popup.members', $s['popup']['members']))><span>وفكّر صاحب الحساب بكوده لو لسه ما استخدمهوش</span></label>
    <div class="row row--2">
      <label class="check"><input type="checkbox" name="popup[mobile]" value="1" @checked($tick('popup.mobile', $s['popup']['mobile']))><span>على الموبايل</span></label>
      <label class="check"><input type="checkbox" name="popup[desktop]" value="1" @checked($tick('popup.desktop', $s['popup']['desktop']))><span>على الكمبيوتر</span></label>
    </div>
    <div class="field"><label for="p-days">اللي قفلها ترجعله بعد كام يوم</label><input type="number" id="p-days" name="popup[repeat_days]" value="{{ old('popup.repeat_days', $s['popup']['repeat_days']) }}" min="1" max="30" step="1" inputmode="numeric" required><p class="hint">من 1 لـ 30. وبترجع كمان مع أول كل شهر جديد.</p>{!! $err('popup.repeat_days') !!}</div>
  </section>

  <section class="card stack" id="mail" aria-labelledby="g-mail">
    <h2 id="g-mail">التذكير بالميل</h2>
    @if (! $ready)<p class="flash flash--err" role="note" style="margin:0">الميل لسه مش متظبط على السيرفر، فمفيش تذكير هيخرج لحد ما يتظبط. الخطوات في <bdi class="code">docs/REPORTS-AND-MAIL.md</bdi>.</p>@endif
    <label class="check"><input type="checkbox" name="mail[reminder]" value="1" @checked($tick('mail.reminder', $s['mail']['reminder']))><span><strong>ابعت تذكير قبل ما الشهر يخلص</strong><br><small class="muted">للي حافظ إيميله في حسابه ولسه ما استخدمش الكود. مرة واحدة في الشهر.</small></span></label>
    <div class="row row--2">
      <div class="field"><label for="mail-days">قبل آخر الشهر بكام يوم</label><input type="number" id="mail-days" name="mail[days]" value="{{ old('mail.days', $s['mail']['days']) }}" min="1" max="20" step="1" inputmode="numeric" required>{!! $err('mail.days') !!}</div>
      <div class="field"><label for="mail-hour">من الساعة كام (بتوقيت القاهرة)</label><select id="mail-hour" name="mail[hour]">@foreach (range(8, 21) as $h)<option value="{{ $h }}" @selected((int) old('mail.hour', $s['mail']['hour']) === $h)>{{ $hour($h) }}</option>@endforeach</select>{!! $err('mail.hour') !!}</div>
    </div>
    <label class="check"><input type="checkbox" name="mail[start]" value="1" @checked($tick('mail.start', $s['mail']['start']))><span>ميل أول الشهر: «الكود الجديد وصل»</span></label>
    <label class="check"><input type="checkbox" name="mail[last]" value="1" @checked($tick('mail.last', $s['mail']['last']))><span>ميل آخر يوم: «النهارده آخر يوم في الكود»</span></label>
    <p class="hint" style="margin:0">بيتبعتوا على دفعات صغيرة مع زيارات الموقع واللوحة، ولو اليوم عدّى من غير زيارات بيخرجوا مع أول زيارة. شكل الميلات والتجربة في <a href="{{ url('/admin/mails') }}">«الميلات»</a>.</p>
  </section>

  <button type="submit" class="btn btn--primary btn--block">احفظ</button>
</form>

<section class="section section-gap" id="who" aria-labelledby="g-who">
  <div class="between"><h2 id="g-who">التذكير وصل لمين <small class="muted">في {{ $name }}</small></h2>@include('admin.partials.report-panel', ['action' => '/admin/data/monthly-mails', 'title' => 'تقرير تذكير كود الشهر', 'class' => 'btn--sm'])</div>
  @if (count($months) > 1)
  <nav class="chips" aria-label="الشهر" style="margin-bottom:0">
    @foreach ($months as $m)<a class="chip" href="{{ url('/admin/monthly') }}?month={{ $m }}#who" @if ($m === $month) aria-current="true" @endif>{{ MonthlyCode::label($m) }}</a>@endforeach
  </nav>
  @endif
  @if (count($kinds) > 1)
  <nav class="chips" aria-label="الميل" style="margin-bottom:0">
    @foreach ($kinds as $k)<a class="chip" href="{{ url('/admin/monthly') }}?{{ http_build_query(['month' => $month, 'kind' => $k]) }}#who" @if ($k === $kind) aria-current="true" @endif>{{ MonthlyMail::KINDS[$k] }}</a>@endforeach
  </nav>
  @endif
  <nav class="chips" aria-label="الحالة" style="margin-bottom:0">
    <a class="chip" href="{{ $link([]) }}#who" @if ($state === '') aria-current="true" @endif>الكل ({{ Fmt::num(array_sum($counts)) }})</a>
    @foreach ($shown as $k => [$label])<a class="chip" href="{{ $link(['state' => $k]) }}#who" @if ($k === $state) aria-current="true" @endif>{{ $label }} ({{ Fmt::num($counts[$k]) }})</a>@endforeach
  </nav>
  <p class="hint" style="margin:0">«اتبعتت» معناها إن سيرفر الميل استلمها مننا. مانعرفش العميل فتحها ولا راحت Spam.</p>
  @if ($people->isEmpty())
    @include('admin.partials.empty-state', ['text' => $state !== '' ? 'مفيش حد في الحالة دي.' : 'لسه مفيش حسابات على الموقع في شهر '.$name.'.'])
  @else
  <ul class="plain card who">
    @foreach ($people as $p)
      @php [$label, $tone] = MonthlyReach::STATES[$p->state]; @endphp
      <li>
        <span class="who__name"><a href="{{ url('/admin/customers/'.$p->phone) }}">{{ $p->name }}</a> <bdi class="code muted">{{ $p->phone }}</bdi></span>
        <span class="who__state"><span class="badge badge--{{ $tone }}">{{ $label }}</span>
          @if ($p->state === 'sent')<small><bdi class="code">{{ $p->sent_to }}</bdi> · {{ Fmt::date(Carbon::parse($p->sent_at)) }} {{ Fmt::digits(Carbon::parse($p->sent_at)->format('H:i')) }}</small>
          @elseif ($p->state === 'failed')<small class="late">{{ MonthlyReach::reason($p) }} · <bdi class="code">{{ $p->sent_to }}</bdi></small>@endif</span>
        @if ($p->state === 'failed' && $month === $now['month'])
        <form method="post" action="{{ url('/admin/monthly/mails/'.$p->mail_id.'/again') }}" data-ajax>@csrf<button type="submit" class="btn btn--sm" aria-label="ابعت تاني لـ {{ $p->name }}">ابعت تاني</button></form>
        @endif
      </li>
    @endforeach
  </ul>
  @include('admin.partials.monthly-pager', ['list' => $people])
  @endif
</section>

<section class="section section-gap" id="used" aria-labelledby="g-used">
  <div class="between"><h2 id="g-used">مين استخدمه في {{ $name }}</h2><a class="btn btn--sm" href="{{ url('/admin/data') }}">نزّلها من التقارير</a></div>
  <div class="tiles tiles--three" style="margin-bottom:0">
    <div class="tile"><span class="tile__label">مستحقين</span><b class="tile__value">{{ Fmt::num($figures['entitled']) }}</b></div>
    <div class="tile"><span class="tile__label">استخدموا</span><b class="tile__value">{{ Fmt::num($figures['used']) }}</b></div>
    <div class="tile"><span class="tile__label">إجمالي الخصم</span><b class="tile__value">{{ Fmt::money($figures['saved']) }}</b></div>
  </div>
  <p class="hint" style="margin:0">مستحقين = كل الحسابات اللي اتفتحت قبل آخر الشهر. الطلب الملغي مش محسوب.</p>
  @if ($uses->isEmpty())
    @include('admin.partials.empty-state', ['text' => 'لسه محدش استخدم كود '.$name.'.'])
  @else
  <ul class="plain card who">
    @foreach ($uses as $o)
      <li>
        <span class="who__name"><a href="{{ url('/admin/customers/'.$o->phone) }}">{{ $o->customer_name }}</a> <bdi class="code muted">{{ $o->phone }}</bdi></span>
        <span class="who__state"><a href="{{ url('/admin/orders/'.$o->id) }}"><bdi class="code">{{ $o->code }}</bdi></a> <small>{{ Fmt::date($o->created_at) }}</small></span>
        <b>{{ Fmt::money($o->monthly_discount) }}</b>
      </li>
    @endforeach
  </ul>
  @include('admin.partials.monthly-pager', ['list' => $uses])
  @endif
</section>
@endsection
