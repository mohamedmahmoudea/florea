<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#482D43">
<title>@yield('title', 'لوحة التحكم') — فلوريا</title>
<link rel="icon" href="{{ url('favicon.ico') }}">
<link rel="stylesheet" href="{{ url('admin/admin.css') }}?v={{ filemtime(public_path('admin/admin.css')) }}">
<script src="{{ url('admin/admin.js') }}?v={{ filemtime(public_path('admin/admin.js')) }}" defer></script>
@stack('head')
</head>
@php
    $tab = $tab ?? '';
    $badges = ['today' => 'urgent', 'orders' => 'new', 'unfinished' => 'unfinished']; // what each one counts, as /admin/badge names it
    $nav = [
        'today' => ['النهارده', url('/admin'), '<path d="M4 7a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2z"/><path d="M8 3v4M16 3v4M4 11h16"/><path d="M9 16l2 2 4-4"/>'],
        'orders' => ['الطلبات', url('/admin/orders'), '<path d="M6 8h12l-1 12H7z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>'],
        'products' => ['المنتجات', url('/admin/products'), '<path d="M20 12v8H4v-8"/><path d="M2 8h20v4H2z"/><path d="M12 8v12"/><path d="M12 8c-2 0-4-1-4-3s3-2 4 1c1-3 4-3 4-1s-2 3-4 3z"/>'],
        'more' => ['المزيد', url('/admin/more'), '<circle cx="5" cy="12" r="1.4"/><circle cx="12" cy="12" r="1.4"/><circle cx="19" cy="12" r="1.4"/>'],
    ];
    // the sidebar has room for one more; on a phone it is inside «المزيد», which carries its count
    $side = array_slice($nav, 0, 3) + ['unfinished' => ['ما كمّلوش', url('/admin/unfinished'), '<circle cx="12" cy="12" r="8.500"/><path d="M12 7.500V12l3 2"/>']] + $nav;
@endphp
<body data-badge-url="{{ url('/admin/badge') }}">
<a class="skip" href="#main">روح للمحتوى</a>
<div class="app">
  <header class="topbar"><a href="{{ url('/admin') }}"><img src="{{ url('admin/logo-ar.svg') }}" alt="فلوريا" width="72" height="46"></a>@include('admin.partials.bell', ['id' => 'bell-top'])@include('admin.partials.stores')</header>
  <nav class="sidebar" aria-label="القائمة الرئيسية">
    <a class="brand" href="{{ url('/admin') }}"><img src="{{ url('admin/logo-ar.svg') }}" alt="فلوريا" width="100" height="64"></a>
    @include('admin.partials.bell', ['id' => 'bell-side'])
    @foreach ($side as $key => [$label, $href, $icon])
      <a href="{{ $href }}" @if ($tab === $key) aria-current="page" @endif><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icon !!}</svg><span>{{ $label }}</span>@if (isset($badges[$key]))<span class="tab-badge" data-badge="{{ $badges[$key] }}" hidden></span>@endif</a>
    @endforeach
    @include('admin.partials.stores')
  </nav>
  <main class="main" id="main">
    @include('admin.partials.flash')
    @yield('content')
  </main>
  <nav class="tabs" aria-label="التبويبات">
    @foreach ($nav as $key => [$label, $href, $icon])
      @php $count = $key === 'more' ? 'unfinished' : ($badges[$key] ?? null); @endphp
      <a href="{{ $href }}" @if ($tab === $key || $key === 'more' && $tab === 'unfinished') aria-current="page" @endif><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icon !!}</svg><span>{{ $label }}</span>@if ($count)<span class="tab-badge" data-badge="{{ $count }}" hidden></span>@endif</a>
    @endforeach
  </nav>
</div>
@stack('dialogs')
<div id="fa-toasts" role="status" aria-live="polite"></div>
@stack('scripts')
</body>
</html>
