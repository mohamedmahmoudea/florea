@php
    use App\Services\StorePages;
    $small = fn ($src) => preg_replace('/-800\.webp$/', '-400.webp', $src);
    $link = fn ($r) => $home.StorePages::FOLDER.'/'.$r['id'].'.html';
@endphp
<section class="section related-sec scallop-up" id="related"{!! $related ? '' : ' hidden' !!}>
    <div class="wrap">
      <div class="sec-head"><p class="eyebrow dark" id="rel-eyebrow">{{ $t['keep'] }}</p><h2 id="rel-title">{{ $t['related'] }}</h2></div>
      <div class="grid rel-grid" id="rel-grid">
@foreach ($related as $r)
        <article class="card"><div class="card-media"><a class="card-img" href="{{ $link($r) }}" tabindex="-1" aria-hidden="true"><img src="{{ $small($r['images'][0]) }}" alt="{{ StorePages::alt($r, $lang) }}" loading="lazy" width="800" height="1000"></a></div>
          <div class="card-body"><span class="card-cat">{{ $categories[$r['cat']][$lang] }}</span><h3><a href="{{ $link($r) }}">{{ $r[$lang] }}</a></h3><div class="card-buy"><span class="price">{!! StorePages::priceOf($r, $lang, old: false) !!}</span></div></div></article>
@endforeach
      </div>
    </div>
  </section>
