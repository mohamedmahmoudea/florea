{{-- Length, width, height, diameter: a number, or from and to. $n the post's name ('dims', 'sizes[3]'), $id for the labels, $d the values by column --}}
@php use App\Support\Dimensions; $plain = fn ($v) => ($x = Dimensions::number($v)) === null ? '' : Dimensions::plain($x); @endphp
<div class="measures">
  <div class="field measures__unit"><label for="{{ $id }}-unit">الأبعاد بالـ</label><select id="{{ $id }}-unit" name="{{ $n }}[unit]">@foreach (['cm' => 'سنتيمتر', 'mm' => 'ملليمتر', 'm' => 'متر'] as $k => $label)<option value="{{ $k }}" @selected(($d['unit'] ?? 'cm') === $k)>{{ $label }}</option>@endforeach</select></div>
  @foreach (Dimensions::SIDES as $k => $side)
  <div class="field measures__side"><label for="{{ $id }}-{{ $side }}">{{ Dimensions::LABELS[$k]['ar'] }}</label>
    <div class="measures__pair">
      <input type="text" id="{{ $id }}-{{ $side }}" name="{{ $n }}[{{ $side }}_from]" value="{{ $plain($d[$side.'_from'] ?? null) }}" maxlength="7" inputmode="decimal" autocomplete="off">
      <span>إلى</span>
      <input type="text" name="{{ $n }}[{{ $side }}_to]" value="{{ $plain($d[$side.'_to'] ?? null) }}" maxlength="7" inputmode="decimal" autocomplete="off" aria-label="{{ Dimensions::LABELS[$k]['ar'] }} إلى">
    </div></div>
  @endforeach
  <p class="hint">المقاس الثابت يتكتب في الخانة الأولى بس. «إلى» لو بيختلف من قطعة لقطعة.</p>
</div>
