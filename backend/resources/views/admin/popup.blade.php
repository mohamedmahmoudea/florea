@extends('admin.layout')
@section('title', 'نافذة العروض')
@section('content')
@php
    $v = fn ($k, $d = '') => old($k, $d);
    $err = fn ($k) => $errors->has($k) ? '<p class="field-error" role="alert">'.e($errors->first($k)).'</p>' : '';
    $style = old('style', $p['style']);
    $offers = $products->filter(fn ($x) => $x->visible && $x->struckPrice());
@endphp
<div class="page-head"><div><h1>نافذة العروض</h1><p class="lede">النافذة اللي بتظهر للزائر بعد ثواني من دخوله المتجر. الشرح كله في <bdi class="code">docs/POPUP.md</bdi>.</p></div><div class="actions"><a class="btn btn--sm" href="{{ url('/admin/more') }}">رجوع</a></div></div>

<form method="post" action="{{ url('/admin/popup') }}" data-ajax class="stack">
  @csrf @method('PUT')
  <div class="card stack">
    <label class="check"><input type="checkbox" name="on" value="1" @checked(old('on', $p['on']))><span><strong>النافذة شغّالة</strong> — شيل العلامة دي علشان تقفلها خالص من المتجر.</span></label>
    <div>
      <h2 id="g-style" style="margin-bottom:12px">شكل النافذة</h2>
      <div class="opts" role="radiogroup" aria-labelledby="g-style">
        <label class="opt"><input type="radio" name="style" value="photo" @checked($style === 'photo')><span>صورة منتج<small>صورة المنتج وسعره قبل وبعد الخصم، من صفحة المنتج نفسه</small></span></label>
        <label class="opt"><input type="radio" name="style" value="list" @checked($style === 'list')><span>قائمة عروض<small>عنوان، ومن عرض لـ ٦ عروض تختارهم من المنتجات اللي عليها خصم</small></span></label>
      </div>
      {!! $err('style') !!}
    </div>
  </div>

  <div class="card stack">
    <h2>لو اخترت «صورة منتج»</h2>
    <div class="field"><label for="product">المنتج</label>
      <select id="product" name="product">
        @foreach ($products as $x)
          <option value="{{ $x->id }}" @selected(old('product', $p['product']) === $x->id)>{{ $x->name_ar }} — {{ $x->salePrice() }} ج@if ($x->struckPrice()) بدل {{ $x->struckPrice() }}@endif{{ $x->visible ? '' : ' (مخفي)' }}</option>
        @endforeach
      </select>
      <p class="hint">النافذة بتظهر بس لو المنتج ظاهر وعليه خصم (نسبة، أو «سعر قديم»). الطلب بيتحسب بسعر المنتج نفسه، فلو عايز تغيّر السعر أو توقّف العرض عدّله من «المنتجات».</p>
      {!! $err('product') !!}
    </div>
    @if ($offers->isNotEmpty())
      <p class="hint">المنتجات اللي عليها خصم دلوقتي: {{ $offers->map(fn ($x) => $x->name_ar.' ('.$x->salePrice().' بدل '.$x->struckPrice().')')->implode('، ') }}.</p>
    @endif
  </div>

  <div class="card stack">
    <h2>لو اخترت «قائمة عروض»</h2>
    <p class="hint" role="note" style="margin:0">كل سطر في القائمة منتج عليه خصم فعلًا، والمتجر بيكتب السطر لوحده من المنتج: اسمه وسعره والسعر القديم. يعني اللي مكتوب في النافذة هو نفس اللي الشنطة والطلب بيحسبوه. لو وقّفت الخصم من «المنتجات» السطر بيختفي لوحده. الباكدج (زي البوكيه مع الميدالية) بيتعمل منتج لوحده بسعره وسعره القديم.</p>
    <div class="row row--2">
      <div class="field"><label for="title_ar">العنوان بالعربي</label><input type="text" id="title_ar" name="title_ar" value="{{ $v('title_ar', $p['title']['ar']) }}" maxlength="80" placeholder="وايت فرايداي 🤍">{!! $err('title_ar') !!}</div>
      <div class="field"><label for="title_en">العنوان بالإنجليزي</label><input type="text" id="title_en" name="title_en" value="{{ $v('title_en', $p['title']['en']) }}" maxlength="80" dir="ltr" placeholder="White Friday 🤍">{!! $err('title_en') !!}</div>
    </div>
    <div class="field"><span class="label" id="g-items">العروض اللي تظهر (لحد {{ \App\Support\Popup::MAX_ITEMS }})</span>
      @php $picked = (array) old('items', $p['items']); @endphp
      @forelse ($offers as $x)
        <label class="check"><input type="checkbox" name="items[]" value="{{ $x->id }}" @checked(in_array($x->id, $picked, true))><span>{{ $x->name_ar }} — {{ $x->salePrice() }} ج بدل {{ $x->struckPrice() }}</span></label>
      @empty
        <p class="flash flash--err" role="note" style="margin:0">مفيش منتج عليه خصم دلوقتي، فمفيش عروض تتحط في القائمة. افتح «المنتجات»، حدد المنتج ودوس «خصم»، وارجع هنا.</p>
      @endforelse
      {!! $err('items') !!}
    </div>
    <p class="hint">في «صورة منتج» العنوان والعروض والزرار دول مش بيظهروا: النافذة بتاخد اسم المنتج وصورته وسعره من صفحته. ومتتمسحش، فتقدر ترجع لها بعدين.</p>
  </div>

  <div class="card stack">
    <h2>زرار (اختياري، لقائمة العروض)</h2>
    <div class="row row--2">
      <div class="field"><label for="cta_ar">كلمة الزرار بالعربي</label><input type="text" id="cta_ar" name="cta_ar" value="{{ $v('cta_ar', $p['cta']['ar']) }}" maxlength="40" placeholder="شوف العروض">{!! $err('cta_ar') !!}</div>
      <div class="field"><label for="cta_en">كلمة الزرار بالإنجليزي</label><input type="text" id="cta_en" name="cta_en" value="{{ $v('cta_en', $p['cta']['en']) }}" maxlength="40" dir="ltr" placeholder="See the offers">{!! $err('cta_en') !!}</div>
    </div>
    <div class="field"><label for="link">اللينك</label><input type="text" id="link" name="link" value="{{ $v('link', $p['link']) }}" maxlength="300" dir="ltr" placeholder="#shop">
      <p class="hint">صفحة من المتجر زي <bdi class="code">#shop</bdi> أو <bdi class="code">?cat=bouquets#shop</bdi>، أو لينك كامل يبدأ بـ https://. سيبه فاضي ومن غير زرار.</p>{!! $err('link') !!}</div>
  </div>

  <div class="card stack">
    <h2>المواعيد (اختياري)</h2>
    <div class="row row--2">
      <div class="field"><label for="start">تبدأ يوم</label><input type="date" id="start" name="start" value="{{ $v('start', $p['start']) }}">{!! $err('start') !!}</div>
      <div class="field"><label for="end">آخر يوم</label><input type="date" id="end" name="end" value="{{ $v('end', $p['end']) }}">{!! $err('end') !!}</div>
    </div>
    <p class="hint">فاضيين = النافذة شغّالة على طول طول ما العلامة اللي فوق متعلّمة. آخر يوم بيكون محسوب كله.</p>
  </div>

  <div class="card stack">
    <h2>تظهر كل قد إيه</h2>
    <div class="row row--2">
      <div class="field"><label for="repeat">تظهر للزائر نفسه</label>
        <select id="repeat" name="repeat">
          @foreach (['visit' => 'في كل زيارة', 'days' => 'مرة كل عدد من الأيام', 'once' => 'مرة واحدة لكل زائر'] as $k => $name)
            <option value="{{ $k }}" @selected(old('repeat', $p['repeat']) === $k)>{{ $name }}</option>
          @endforeach
        </select>{!! $err('repeat') !!}</div>
      <div class="field"><label for="days">كل كام يوم</label><input type="number" id="days" name="days" value="{{ $v('days', $p['days']) }}" min="1" max="{{ \App\Support\Popup::MAX_DAYS }}" inputmode="numeric" dir="ltr"><p class="hint">لو اخترت «مرة كل عدد من الأيام».</p>{!! $err('days') !!}</div>
    </div>
    <p class="hint">«في كل زيارة»: لو قفل النافذة وفتح الموقع تاني تظهر له، بس مرة واحدة في الزيارة ومش وهو بيتنقل بين الصفحات. ونافذة واحدة بس في الزيارة: دي، أو نافذة كود الخصم الشهري لو شغّالة.</p>
  </div>

  <button type="submit" class="btn btn--primary btn--block">احفظ النافذة</button>
  <p class="hint muted">التغيير بيوصل المتجر خلال دقيقة. أي تعديل في كلام النافذة أو عروضها بيخلّيها تظهر تاني للي قفلها قبل كده، من الزيارة الجاية.</p>
</form>
@endsection
