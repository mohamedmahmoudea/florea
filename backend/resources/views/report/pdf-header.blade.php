@if ($first)
<table class="band" width="100%"><tr>
  <td style="height: {{ 36 * $k }}mm; text-align: right; width: 38%;"><img src="{{ $brand->logo }}" style="height: {{ 27 * $k }}mm;"></td>
  <td style="height: {{ 36 * $k }}mm; text-align: left; width: 62%;">
    <div class="head-title">{{ $title }}</div>
    <div style="font-size: 5pt;">&nbsp;</div>{{-- mPDF drops margins inside a cell, and Amiri's long tails (ح، ج) reach the line below --}}
    @foreach ($lines as $line)<div class="head-line">{{ $line }}</div>@endforeach
  </td>
</tr></table>
<div style="height: 1.1mm; background-color: {{ $brand->color('accent') }};"></div>
@else
<table class="slim" width="100%"><tr>
  <td style="text-align: right;"><b>{{ $brand->name }}</b></td>
  <td style="text-align: left;">{{ $title }}@if ($lines[0] ?? null) · {{ $lines[0] }}@endif</td>
</tr></table>
@endif
