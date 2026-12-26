{{-- One product card of a listing or a guide, the same markup as cardHTML() in assets/js/common.js; assets/js/collection.js brings the
     price up to date and adds the heart and the bag button. $p: product, $categories, $lang, $home, $first: one of the first photos of the page --}}
@php
    use App\Services\StorePages;
    $src = $p['images'][0];
    $small = preg_replace('/-800\.webp$/', '-400.webp', $src);
    $srcset = preg_match('/-800\.webp$/', $src) ? ' srcset="'.e($small).' 400w, '.e($src).' 800w" sizes="(max-width:767px) 46vw, (max-width:1099px) 31vw, 290px"' : '';
    $link = $home.StorePages::FOLDER.'/'.$p['id'].'.html';
@endphp
<article class="card"><div class="card-media"><a class="card-img" href="{{ $link }}" tabindex="-1" aria-hidden="true"><img src="{{ $small }}"{!! $srcset !!} alt="{{ StorePages::alt($p, $lang) }}" {!! $first ? 'fetchpriority="high"' : 'loading="lazy"' !!} width="800" height="1000"></a></div>
<div class="card-body"><span class="card-cat">{{ $categories[$p['cat']][$lang] }}</span><h3><a href="{{ $link }}">{{ $p[$lang] }}</a></h3><div class="card-buy"><span class="price">{!! StorePages::priceOf($p, $lang) !!}</span></div></div></article>
