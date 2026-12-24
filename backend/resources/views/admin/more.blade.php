@extends('admin.layout')
@section('title', 'المزيد')
@section('content')
@php
    $icons = [
        'customers' => '<circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/><path d="M16 5.2a3 3 0 0 1 0 5.6M18 14.4c1.8.8 3 2.6 3 5.6"/>',
        'unfinished' => '<circle cx="12" cy="12" r="8.500"/><path d="M12 7.500V12l3 2"/>',
        'profit' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'data' => '<ellipse cx="12" cy="6" rx="7" ry="3"/><path d="M5 6v12c0 1.700 3.100 3 7 3s7-1.300 7-3V6M5 12c0 1.700 3.100 3 7 3s7-1.300 7-3"/>',
        'mails' => '<rect x="3" y="5" width="18" height="14" rx="3"/><path d="M4 7.5l8 6 8-6"/>',
        'categories' => '<rect x="4" y="4" width="7" height="7" rx="2"/><rect x="13" y="4" width="7" height="7" rx="2"/><rect x="4" y="13" width="7" height="7" rx="2"/><rect x="13" y="13" width="7" height="7" rx="2"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 3v3M12 18v3M3 12h3M18 12h3M5.6 5.6l2.1 2.1M16.3 16.3l2.1 2.1M18.4 5.6l-2.1 2.1M7.7 16.3l-2.1 2.1"/>',
        'theme' => '<path d="M12 3a9 9 0 1 0 9 9c0-1.7-1.2-2.4-2.6-2.1-2 .5-4.4-1.8-3.9-3.9C15 4.600 13.700 3 12 3z"/><circle cx="8.500" cy="12" r="1"/><circle cx="12" cy="16.500" r="1"/><circle cx="15.500" cy="12.500" r="1"/>',
        'ambience' => '<path d="M5 19C5 11 9.500 6 19 5c.6 9-4 14-11 13.200M5 19c2-5 5-8 9-9.500"/>',
        'popup' => '<rect x="4" y="5" width="16" height="14" rx="3"/><path d="M8 10h8M8 14h5"/>',
        'monthly' => '<rect x="4" y="5" width="16" height="15" rx="3"/><path d="M4 10h16M8.500 3v4M15.500 3v4M9.500 17.500l5-5"/><circle cx="9.700" cy="13.200" r=".8"/><circle cx="14.300" cy="16.800" r=".8"/>',
        'family' => '<circle cx="7" cy="8" r="2.6"/><circle cx="17" cy="8" r="2.6"/><circle cx="12" cy="16" r="2.6"/><path d="M9.600 8h4.800M8.300 10.300l2.400 3.500M15.700 10.300l-2.400 3.500"/>',
        'backup' => '<path d="M12 4v11M7 11l5 5 5-5"/><path d="M5 20h14"/>',
        'logout' => '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/><path d="M10 16l-4-4 4-4M6 12h10"/>',
    ];
@endphp
<div class="page-head"><div><h1>المزيد</h1><p class="lede">الإعدادات والأدوات اللي مش بتحتاجها كل يوم.</p></div></div>
<div class="menu">
  <a href="{{ url('/admin/customers') }}"><span class="ico"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons['customers'] !!}</svg></span><span><strong>العملاء</strong><small>مين اشترى منك وكام مرة</small></span></a>
  <a href="{{ url('/admin/unfinished') }}"><span class="ico"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons['unfinished'] !!}</svg></span><span><strong>ما كمّلوش</strong><small>كتبوا رقمهم في الطلب أو الحساب ووقفوا في النص</small></span><span class="tab-badge" data-badge="unfinished" hidden></span></a>
  <a href="{{ url('/admin/profit') }}"><span class="ico"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons['profit'] !!}</svg></span><span><strong>الأرباح</strong><small>المبيعات والتكلفة وصافي الربح، وملف PDF أو Excel</small></span></a>
  <a href="{{ url('/admin/data') }}"><span class="ico"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons['data'] !!}</svg></span><span><strong>البيانات والتقارير</strong><small>نزّل أي جدول PDF أو Excel، أو كل البيانات في ملف واحد</small></span></a>
  <a href="{{ url('/admin/categories') }}"><span class="ico"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons['categories'] !!}</svg></span><span><strong>الفئات</strong><small>اسم الفئة وترتيبها وإظهارها</small></span></a>
  <a href="{{ url('/admin/settings') }}"><span class="ico"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons['settings'] !!}</svg></span><span><strong>الإعدادات</strong><small>واتساب، العربون، المحافظات</small></span></a>
  <a href="{{ url('/admin/mails') }}"><span class="ico"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons['mails'] !!}</svg></span><span><strong>الميلات</strong><small>ميلات الطلبات للعميل وتنبيهاتك: شغّل واقفل وشوف شكلها</small></span></a>
  <a href="{{ url('/admin/theme') }}"><span class="ico"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons['theme'] !!}</svg></span><span><strong>شكل الموقع</strong><small>المزاج والموسم والفاتح أو الداكن</small></span></a>
  <a href="{{ url('/admin/ambience') }}"><span class="ico"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons['ambience'] !!}</svg></span><span><strong>أجواء الموسم</strong><small>تلج وورق شجر وبتلات وأنوار في بانر الصفحة الرئيسية، حسب الفصل والمناسبة</small></span></a>
  <a href="{{ url('/admin/popup') }}"><span class="ico"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons['popup'] !!}</svg></span><span><strong>نافذة العروض</strong><small>النافذة اللي بتظهر لأول زيارة: شغّلها أو اقفلها أو غيّر كلامها</small></span></a>
  <a href="{{ url('/admin/monthly') }}"><span class="ico"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons['monthly'] !!}</svg></span><span><strong>كود الخصم الشهري</strong><small>خصم كل شهر لصاحب الحساب: القيمة والنافذة والتذكير، ومين استخدمه</small></span></a>
  <a href="{{ url('/admin/family') }}"><span class="ico"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons['family'] !!}</svg></span><span><strong>عائلة المتاجر</strong><small>رفيق وسُمو وفلوريا مع بعض: الشريط والحملة والهدايا الكاملة والأكواد</small></span></a>
  <a href="{{ url('/admin/catalog-backup') }}"><span class="ico"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons['backup'] !!}</svg></span><span><strong>حدّث النسخة الاحتياطية</strong><small>نزّل catalog.json بآخر تعديلاتك. حط الملف مكان <bdi class="code">data/catalog.json</bdi> في الريبو واعمله commit.</small></span></a>
  <form method="post" action="{{ url('/admin/logout') }}">@csrf
    <button type="submit" class="danger"><span class="ico"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons['logout'] !!}</svg></span><span><strong>تسجيل الخروج</strong><small>اخرج من اللوحة على الجهاز ده</small></span></button>
  </form>
</div>
@endsection
