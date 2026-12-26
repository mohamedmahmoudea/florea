@extends('admin.layout')
@section('title', $isNew ? 'منتج جديد' : 'تعديل '.$product->name_ar)
@php
  $v = fn ($k, $d = '') => old($k, $product->{$k} ?? $d);
@endphp
@section('content')
<div class="page-head">
  <div><h1>{{ $isNew ? 'منتج جديد' : 'تعديل المنتج' }}</h1>@unless ($isNew)<p class="lede"><span class="code">{{ $product->id }}</span></p>@endunless</div>
  <div class="actions"><a class="btn btn--sm" href="{{ url('/admin/products') }}">رجوع للمنتجات</a></div>
</div>

<form method="post" action="{{ $isNew ? url('/admin/products') : url('/admin/products/'.$product->id) }}" data-ajax class="card stack">
  @csrf
  @unless ($isNew)@method('PUT')@endunless
  @if ($errors->any())<p class="form-error" role="alert">فيه خانات محتاجة تتصلّح.</p>@endif

  <div class="field">
    <label for="id">الكود (بالإنجليزي)</label>
    @if ($isNew)
      <input type="text" id="id" name="id" value="{{ $v('id') }}" dir="ltr" inputmode="latin" autocapitalize="off" autocomplete="off" pattern="[a-z0-9]+(-[a-z0-9]+)*" minlength="2" maxlength="60" required>
      <p class="hint">حروف إنجليزي صغيرة وأرقام وشرطة بس، مثلًا rose-box. مش هيتغيّر بعد كده.</p>
    @else
      <input type="text" id="id" value="{{ $product->id }}" dir="ltr" disabled>
    @endif
    @error('id')<p class="field-error" role="alert">{{ $message }}</p>@enderror
  </div>

  <div class="row row--2">
    <div class="field"><label for="name_ar">الاسم بالعربي</label><input type="text" id="name_ar" name="name_ar" value="{{ $v('name_ar') }}" maxlength="120" required>@error('name_ar')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
    <div class="field"><label for="name_en">الاسم بالإنجليزي</label><input type="text" id="name_en" name="name_en" value="{{ $v('name_en') }}" dir="ltr" maxlength="120" required>@error('name_en')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
  </div>

  <div class="field"><label for="category_id">الفئة</label>
    <select id="category_id" name="category_id" required>
      <option value="">اختار الفئة</option>
      @foreach ($categories as $c)<option value="{{ $c->id }}" @selected($v('category_id') === $c->id)>{{ $c->name_ar }}</option>@endforeach
    </select>
    @error('category_id')<p class="field-error" role="alert">{{ $message }}</p>@enderror
  </div>
  <div class="field"><label for="sub">المجموعة جوه الفئة</label>
    <select id="sub" name="sub">
      <option value="">من غير مجموعة</option>
      @foreach (config('florea.product_groups') as $cid => $groups)
      <optgroup label="{{ $categories->firstWhere('id', $cid)?->name_ar ?? $cid }}">
        @foreach ($groups as $gid => $label)<option value="{{ $gid }}" @selected($v('sub') === $gid)>{{ $label }}</option>@endforeach
      </optgroup>
      @endforeach
    </select>
    <p class="hint">بتحدد مكان المنتج في منيو المتجر. اختار من المجموعات اللي تحت نفس الفئة.</p>
    @error('sub')<p class="field-error" role="alert">{{ $message }}</p>@enderror
  </div>

  @php $on = (bool) old('discount_on', $product->discount_percent !== null); @endphp
  <fieldset class="prices" data-prices-form>
    <legend class="sr">السعر والخصم</legend>
    <div class="row row--2">
      <div class="field"><label for="price">السعر الأساسي (ج.م)</label><input type="text" id="price" name="price" value="{{ $v('price', '') ?: '' }}" maxlength="6" inputmode="numeric" autocomplete="off" data-number required>@error('price')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
      <div class="field"><label for="old_price">السعر القديم المتشطّب</label><input type="text" id="old_price" name="old_price" value="{{ $v('old_price') }}" maxlength="6" inputmode="numeric" autocomplete="off" data-number><p class="hint">اختياري، لازم يكون أكبر من السعر.</p>@error('old_price')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
    </div>
    {{-- written by admin/prices.js on every key --}}
    <div class="site-price" data-site-price aria-live="polite" hidden>
      <p class="label">سعر البيع على الموقع</p>
      <p class="site-price__now"><strong data-now></strong><s data-was></s><span class="badge badge--rose" data-off></span></p>
      <p data-note></p>
      <button type="button" class="btn btn--sm" data-keep></button>
    </div>
    <div class="field" role="radiogroup" aria-labelledby="l-discount"><span class="label" id="l-discount">الخصم</span>
      <div class="opts opts--two">
        <label class="opt"><input type="radio" name="discount_on" value="0" @checked(! $on)><span>من غير خصم</span></label>
        <label class="opt"><input type="radio" name="discount_on" value="1" @checked($on)><span>عليه خصم</span></label>
      </div>
    </div>
    <div class="field" data-percent><label for="discount_percent">نسبة الخصم %</label><input type="text" id="discount_percent" name="discount_percent" value="{{ $v('discount_percent') }}" data-max="{{ \App\Models\Product::MAX_DISCOUNT }}" maxlength="2" inputmode="numeric" autocomplete="off" data-number>@error('discount_percent')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
  </fieldset>
  <div class="row row--2">
    <div class="field"><label for="lead_days">أيام التجهيز</label><input type="number" id="lead_days" name="lead_days" value="{{ $v('lead_days', 3) }}" min="1" max="30" step="1" inputmode="numeric" required>@error('lead_days')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
    <div class="field"><label for="cost">التكلفة (ج.م)</label><input type="text" id="cost" name="cost" value="{{ $v('cost') }}" maxlength="6" inputmode="numeric" autocomplete="off" data-number><p class="hint">اختياري: القطعة بتتكلف عليك كام (خامات وتغليف وشغل). ليك إنت بس، بتتحسب منها «الأرباح» ومابتظهرش في المتجر.</p>@error('cost')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
  </div>

  @include('admin.products.sizes')

  <div class="field"><label for="desc_ar">الوصف بالعربي</label><textarea id="desc_ar" name="desc_ar" maxlength="2000">{{ $v('desc_ar') }}</textarea>@error('desc_ar')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
  <div class="field"><label for="desc_en">الوصف بالإنجليزي</label><textarea id="desc_en" name="desc_en" dir="ltr" maxlength="2000">{{ $v('desc_en') }}</textarea>@error('desc_en')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>

  <div class="stitch"></div>
  @if ($isNew)
    <p class="hint muted">المنتج بيتعمل مخفي. ضيف صورة بعد الحفظ وبعدين فعّله.</p>
  @else
    <label class="check"><input type="checkbox" name="visible" value="1" @checked((bool) $v('visible', false))> ظاهر في المتجر</label>
    @error('visible')<p class="field-error" role="alert">{{ $message }}</p>@enderror
  @endif
  <label class="check"><input type="checkbox" name="best" value="1" @checked((bool) $v('best', false))> من الأكثر طلبًا</label>
  <label class="check"><input type="checkbox" name="is_new" value="1" @checked((bool) $v('is_new', false))> جديد (بيظهر في «وصل جديد» في الرئيسية)</label>

  <div><button type="submit" class="btn btn--primary btn--block">{{ $isNew ? 'ضيف المنتج' : 'احفظ التعديلات' }}</button></div>
</form>

@unless ($isNew)
<section class="card stack" style="margin-top:16px" id="images" data-url="{{ url('/admin/products/'.$product->id.'/images') }}" data-images='@json($product->imageUrls())'>
  <div><h2>الصور</h2><p class="lede">الصورة الأولى هي اللي بتظهر في الكارت. الصور بتتصغّر على موبايلك قبل الرفع.</p></div>
  <p class="form-error" data-no-image @if ($product->images) hidden @endif role="status">المنتج من غير صورة. المتجر محتاج صورة واحدة على الأقل.</p>
  <ul class="gal" data-gallery></ul>
  <details class="guide" @if (! $product->images) open @endif>
    <summary>الصورة المناسبة شكلها إيه؟</summary>
    <div class="guide__ex">
      <figure><div class="guide__pic"><img src="{{ url('admin/photo-example.webp') }}" alt="" width="400" height="500" loading="lazy"></div><figcaption><b class="ok">كده تمام</b> المنتج كامل في النص، وحواليه مسافة</figcaption></figure>
      <figure><div class="guide__pic guide__pic--cut"><img src="{{ url('admin/photo-example.webp') }}" alt="" width="400" height="500" loading="lazy"></div><figcaption><b class="no">مقصوصة</b> جزء من المنتج بره الصورة</figcaption></figure>
      <figure><div class="guide__pic guide__pic--dark"><img src="{{ url('admin/photo-example.webp') }}" alt="" width="400" height="500" loading="lazy"></div><figcaption><b class="no">ضلمة</b> صوّر جنب شباك بالنهار ومن غير فلاش</figcaption></figure>
    </div>
    <ul>
      <li>بالطول بنسبة 4:5، والأفضل <bdi>1200×1500</bdi> بكسل أو أكبر.</li>
      <li>خلفية سادة لونها هادي، ومن غير كلام أو لوجو على الصورة.</li>
      <li>لو مقاسها مختلف، هنكمّل خلفيتها لوحدها وتشوفها قبل ما تترفع.</li>
    </ul>
  </details>
  <div class="upload">
    <label class="btn btn--sm" for="img-input">+ ضيف صورة</label>
    <input class="sr" type="file" id="img-input" accept="image/jpeg,image/png,image/webp" multiple>
    <div class="fits" data-review hidden></div>
    <div class="progress" data-progress hidden><i></i></div>
    <p class="hint muted" data-status role="status"></p>
  </div>
  <figure class="share" data-share data-src="{{ url('/admin/products/'.$product->id.'/share.jpg') }}" hidden>
    <figcaption><b>كده اللينك هيظهر لما يتبعت</b><span class="muted">على واتساب وفيسبوك. بتتعمل لوحدها من الصورة الأساسية.</span></figcaption>
    <div class="share__card"><img alt="صورة المشاركة" width="1200" height="630"><p>{{ \App\Services\StorePages::title($product->name_ar, 'ar') }}</p></div>
  </figure>
  <hr class="stitch">
  <form method="post" action="{{ url('/admin/products/'.$product->id) }}">@csrf @method('DELETE')
    <button type="submit" class="btn btn--danger btn--sm" data-confirm="تشيل المنتج ده من المتجر؟ (ممكن يتسترجع من القاعدة)">امسح المنتج</button>
  </form>
</section>
@endunless
@endsection
@push('scripts')
<script src="{{ url('admin/sizes.js') }}?v={{ filemtime(public_path('admin/sizes.js')) }}" defer></script>
<script src="{{ url('admin/prices.js') }}?v={{ filemtime(public_path('admin/prices.js')) }}" defer></script>
@endpush
@unless ($isNew)
@push('scripts')
<script src="{{ url('admin/photo-fit.js') }}?v={{ filemtime(public_path('admin/photo-fit.js')) }}" defer></script>
<script src="{{ url('admin/photo-edit.js') }}?v={{ filemtime(public_path('admin/photo-edit.js')) }}" defer></script>
<script src="{{ url('admin/images.js') }}?v={{ filemtime(public_path('admin/images.js')) }}" defer></script>
@endpush
@endunless
