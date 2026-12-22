{{-- «مقاس الورق»: one tap for each size (admin/paper.js remembers it). $papers: of App\Reports\Kit\Paper · $paper: the chosen one · $key: where the browser keeps it --}}
@php
    $words = [
        'a4' => ['A4', 'ورق A4 العادي'], 'a5' => ['A5', 'ورق A5، نص الـ A4'], 'a3' => ['A3', 'ورق A3 الكبير، وفيه كل الأعمدة'],
        'r80' => ['رول 80', 'رول طابعة الفواتير 80 مم'], 'r58' => ['رول 58', 'رول طابعة الفواتير 58 مم'],
    ];
@endphp
<div class="papers" role="radiogroup" aria-label="مقاس الورق" data-papers="{{ $key }}">
  @foreach ($papers as $p)
    <label title="{{ $words[$p][1] }}"><input type="radio" name="paper" value="{{ $p }}" @checked($p === $paper)><span>{{ $words[$p][0] }}</span></label>
  @endforeach
</div>
