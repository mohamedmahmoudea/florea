{{-- /family/ (docs/FAMILY.md): the looks, the campaign, then the bundles. $c: FamilyView's campaign or null. assets/js/collection.js brings the store's own cards up to date --}}
@php
    use App\Services\StorePages;
    $small = fn ($src) => preg_replace('/-800\.webp$/', '-400.webp', $src);
    $link = fn ($p) => $home.StorePages::FOLDER.'/'.$p['id'].'.html';
    $mine = $c ? array_map(fn ($id) => $own[$id], $c['own']) : [];
@endphp
<div class="wrap col fam">
<nav class="crumbs" aria-label="{{ $crumb }}"><ol>
<li><a href="{{ $home }}">{{ $t['home'] }}</a></li>
<li aria-current="page">{{ $title }}</li></ol></nav>
<header class="col-head">
<h1>{{ $title }}</h1>
<p class="col-intro">{{ $lead }}</p>
</header>
@foreach ($family['looks'] as $l)
@include('store.family-look', ['first' => $loop->first])
@endforeach
@if ($mine)
<h2>{{ $t['own'] }}</h2>
<div class="grid col-grid" data-ids="{{ implode(',', array_column($mine, 'id')) }}">
@foreach ($mine as $p)
<article class="card"><div class="card-media"><a class="card-img" href="{{ $link($p) }}" tabindex="-1" aria-hidden="true"><img src="{{ $small($p['images'][0]) }}" alt="{{ StorePages::alt($p, $lang) }}" width="800" height="1000"></a></div>
<div class="card-body"><span class="card-cat">{{ $categories[$p['cat']][$lang] }}</span><h3><a href="{{ $link($p) }}">{{ $p[$lang] }}</a></h3><div class="card-buy"><span class="price">{!! StorePages::priceOf($p, $lang) !!}</span></div></div></article>
@endforeach
</div>
@endif
@if ($c && $c['picks'])
<h2>{{ $t['theirs'] }}</h2>
<div class="grid">
@foreach ($c['picks'] as $x)
@include('store.family-card', ['shop' => $x['shop'], 'p' => $x['product'], 'where' => 'campaign', 'label' => $t['see']])
@endforeach
</div>
@endif
@if ($family['bundles'])
<h2>{{ $t['bundles'] }}</h2>
<ul class="fam-sets">
@foreach ($family['bundles'] as $b)
<li><a href="{{ $home }}family/bundles/{{ $b['slug'] }}/"><span class="fam-thumbs">@foreach ($b['parts'] as $x)
@if ($x['product'])<img src="{{ $small($x['product']['image']) }}" alt="" loading="lazy" width="96" height="120" referrerpolicy="no-referrer">@endif
@endforeach</span><b>{{ $b['title'][$lang] }}</b>@if ($b['blurb'])<small>{{ $b['blurb'][$lang] }}</small>@endif<em>{{ $t['open'] }}</em></a></li>
@endforeach
</ul>
@endif
<p class="fam-sep muted">{{ $t['separate'] }}</p>
</div>
