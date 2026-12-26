{{-- Same markup and text as renderProduct() in assets/js/product.js, which takes over once the page loads. $t: lang/{ar,en}/store.php --}}
@php
    use App\Services\StorePages;
    use App\Support\Dimensions;
    $many = count($p['images']) > 1;
    $small = fn ($src) => preg_replace('/-800\.webp$/', '-400.webp', $src);
    $category = $categories[$p['cat']][$lang];
    $percent = $lang === 'ar' ? App\Support\Fmt::num($deposit) : $deposit;
@endphp
<nav class="crumbs" aria-label="{{ $t['breadcrumb'] }}"><ol>
<li><a href="{{ $home }}#shop">{{ $t['shop'] }}</a></li>
<li><a href="{{ $home.App\Services\StoreCollections::categoryPath($p['cat']) }}">{{ $category }}</a></li>
<li aria-current="page">{{ $p[$lang] }}</li></ol></nav>
<div class="pdp">
<div class="pdp-gallery"><div class="g-main"><div class="g-track">
@foreach ($p['images'] as $i => $src)
<div class="g-slide"><img src="{{ $src }}"{!! StorePages::sources($src) !!} alt="{{ StorePages::alt($p, $lang, $i) }}" {!! $i ? 'loading="lazy"' : 'fetchpriority="high"' !!} width="800" height="1000"></div>
@endforeach
</div>
@if ($p['best'])<span class="badge">{{ $t['best'] }}</span>@endif
</div>
@if ($many)
<ul class="g-thumbs" aria-hidden="true">
@foreach ($p['images'] as $i => $src)
<li><button type="button" tabindex="-1" aria-current="{{ $i === 0 ? 'true' : 'false' }}"><img src="{{ $small($src) }}" alt="" loading="lazy" width="120" height="150"></button></li>
@endforeach
</ul>
@endif
</div>
<div class="pdp-info">
<p class="eyebrow dark">{{ $category }}</p>
<div class="pdp-title"><h1>{{ $p[$lang] }}</h1></div>
<p class="price pdp-price">{!! StorePages::priceOf($p, $lang, both: true) !!}</p>
<p class="pdp-made">{{ str_replace(':days', StorePages::days($p['leadDays'], $lang), $t['made']) }}</p>
<p class="muted pdp-desc">{{ StorePages::description($p, $lang) }}</p>
@if (isset($p['sizes']))
<div class="dims"><b>{{ $t['sizes'] }}</b><dl>
@foreach ($p['sizes'] as $z)
<div><dt>{{ $z[$lang] }}@if (($d = Dimensions::text($z['dims'] ?? null, $lang)) !== '') <bdi>({{ $d }})</bdi>@endif</dt><dd>@if ($z['ok']){!! StorePages::money($z['price'], $lang) !!}@if ($z['old']) <s>{!! StorePages::money($z['old'], $lang) !!}</s>@endif @else{{ $t['out'] }}@endif</dd></div>
@endforeach
</dl></div>
@elseif ($rows = Dimensions::rows($p['dims'] ?? null, $lang))
<div class="dims"><b>{{ $t['dims'] }}</b><dl>
@foreach ($rows as $side => $value)
<div><dt>{{ $side }}</dt><dd><bdi>{{ $value }}</bdi></dd></div>
@endforeach
</dl></div>
@endif
@if (isset($p['customSize']))
<p class="muted"><b>{{ $t['custom'] }}</b> {{ $t['custom_text'] }}</p>
@endif
@if (isset($p['hand']))
<p class="hand-note">{{ $p['hand'][$lang] }}</p>
@endif
<div class="faq-list pdp-acc">
<details open><summary>{{ $t['order'] }}<i></i></summary><div class="faq-a"><ul class="pdp-notes"><li>{{ $t['handmade'] }}</li><li>{{ str_replace(':percent', $percent, $t['deposit']) }}</li></ul></div></details>
<details><summary>{{ $t['shipping'] }}<i></i></summary><div class="faq-a"><p>{{ $t['shipping_text'] }}</p><p>{{ str_replace(':days', StorePages::days($p['leadDays'], $lang), $t['time_text']) }}</p></div></details>
<details><summary>{{ $t['care'] }}<i></i></summary><div class="faq-a"><p>{{ $t['care_text'] }}</p></div></details>
</div>
</div>
</div>
