@extends('admin.layout')
@section('title', 'الإعدادات')
@section('content')
<div class="page-head"><div><h1>الإعدادات</h1><p class="lede">اللي بيظهر للعميل في المتجر.</p></div><div class="actions"><a class="btn btn--sm" href="{{ url('/admin/more') }}">رجوع</a></div></div>
@php $v = fn ($k, $d = '') => old($k, $s->{$k} ?? $d); @endphp
<form method="post" action="{{ url('/admin/settings') }}" data-ajax class="card stack">
  @csrf @method('PUT')
  <div class="row row--2">
    <div class="field"><label for="whatsapp">رقم الواتساب</label><input type="text" id="whatsapp" name="whatsapp" value="{{ $v('whatsapp') }}" dir="ltr" inputmode="numeric" autocomplete="off" required><p class="hint">أرقام بس بكود الدولة، من غير + ولا مسافات. مثال: 201000000000</p>@error('whatsapp')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
    <div class="field"><label for="instagram">حساب إنستجرام</label><input type="text" id="instagram" name="instagram" value="{{ $v('instagram') }}" dir="ltr" autocapitalize="off" autocomplete="off" placeholder="florea.eg"><p class="hint">من غير @. سيبه فاضي لو مفيش حساب.</p>@error('instagram')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
  </div>
  <div class="field" style="max-width:240px"><label for="deposit_percent">نسبة العربون %</label><input type="number" id="deposit_percent" name="deposit_percent" value="{{ $v('deposit_percent', 50) }}" min="0" max="100" step="1" inputmode="numeric" required>@error('deposit_percent')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
  <div class="field"><label for="governorates">المحافظات اللي بتوصّل لها</label><textarea id="governorates" name="governorates" rows="8" required>{{ old('governorates', implode("\n", $s->governorates ?? [])) }}</textarea><p class="hint">محافظة في كل سطر، من غير تكرار.</p>@error('governorates')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
  <div class="field" style="max-width:320px"><label for="price_display">سعر المنتج اللي ليه مقاسات</label><select id="price_display" name="price_display"><option value="from" @selected($v('price_display', 'from') === 'from')>يبدأ من 150 ج.م</option><option value="range" @selected($v('price_display') === 'range')>150 – 450 ج.م</option></select><p class="hint">شكل السعر على كارت المنتج. ممكن تغيّره لمنتج لوحده من صفحته.</p></div>
  <div class="stack">
    <h2>الشريط المتحرك</h2>
    <input type="hidden" name="promo_form" value="1">
    @php $tick = fn ($k) => old('promo_form') ? (bool) old($k) : ($s->{$k} ?? $k === 'promo_on'); @endphp
    <label class="check"><input type="checkbox" name="promo_on" value="1" @checked($tick('promo_on'))><span><strong>الشريط شغّال</strong> — شيل العلامة علشان تقفله خالص من المتجر.</span></label>
    <label class="check"><input type="checkbox" name="promo_closable" value="1" @checked($tick('promo_closable'))><span><strong>الزائر يقدر يقفله</strong> — من غير العلامة دي التحكم في الشريط من هنا بس. ولو سمحت بالقفل: للزيارة دي بس، وبيرجع في الزيارة الجاية أو لو غيّرت الكلام.</span></label>
    <p class="hint">لو فيه موسم شغّال من «المظهر»، جملة الموسم هي اللي بتظهر في الشريط.</p>
  </div>
  <div class="field"><label for="promo_ar">الشريط الترويجي بالعربي</label><input type="text" id="promo_ar" name="promo_ar" value="{{ $v('promo_ar') }}" maxlength="200">@error('promo_ar')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
  <div class="field"><label for="promo_en">الشريط الترويجي بالإنجليزي</label><input type="text" id="promo_en" name="promo_en" value="{{ $v('promo_en') }}" dir="ltr" maxlength="200">@error('promo_en')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
  <div>
    <h2>قياس الزيارات والمبيعات</h2>
    <p class="hint">أرقام حساباتك عند ميتا وجوجل. الخانة الفاضية معناها إن المتجر مابيحمّلش أي حاجة منهم.</p>
  </div>
  <div class="row row--2">
    <div class="field"><label for="pixel_id">رقم بيكسل ميتا</label><input type="text" id="pixel_id" name="pixel_id" value="{{ $v('pixel_id') }}" dir="ltr" inputmode="numeric" maxlength="20" autocomplete="off"><p class="hint">أرقام بس. هتلاقيه في Events Manager.</p>@error('pixel_id')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
    <div class="field"><label for="ga4_id">كود جوجل أناليتكس (Measurement ID)</label><input type="text" id="ga4_id" name="ga4_id" value="{{ $v('ga4_id') }}" dir="ltr" autocapitalize="characters" maxlength="24" autocomplete="off" placeholder="G-"><p class="hint">بيبدأ بـ G-. هتلاقيه في إعدادات حسابك في جوجل أناليتكس.</p>@error('ga4_id')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
  </div>
  <p class="hint">ملف المنتجات لجوجل وميتا: <a href="{{ $feed }}" target="_blank" rel="noopener" dir="ltr">{{ $feed }}</a><br>حط اللينك ده في Google Merchant Center وفي كتالوج ميتا. أسعاره هي أسعار المتجر.</p>
  <button type="submit" class="btn btn--primary btn--block">احفظ الإعدادات</button>
  <p class="hint muted">التغييرات بتظهر في المتجر خلال دقيقة.</p>
</form>
@endsection
