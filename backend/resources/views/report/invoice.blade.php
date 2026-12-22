{{--
  One order on one A4 page. Plain arrays only, so the three shops print the same invoice:
  $parties = [['title' => 'العميل', 'lines' => ['name', ['phone', true]]], …]   (a pair [text, true] reads left to right)
  $items   = [['title', 'detail' => ?, 'qty', 'price' => int|null, 'total' => int|null], …]
  $sums    = [['label', 'value' => int|null, 'strong' => ?bool], …]
  $words   = ['item', 'qty', 'price', 'total'] column labels;  $thanks = ?string;  $note = ?string
--}}
@php($c = $brand->colors)
<table width="100%" style="border-collapse: collapse; margin-bottom: 6mm;"><tr>
@foreach ($parties as $p)
<td width="{{ 98 / count($parties) }}%" style="vertical-align: top; padding: 3mm 4mm; background-color: {{ $c['paper'] }};">
<div style="font-weight: bold; color: {{ $c['dark'] }}; font-size: 11pt;">{{ $p['title'] }}</div>
@foreach (array_filter($p['lines']) as $line)
<div>{{ is_array($line) ? "\u{200E}".$line[0]."\u{200E}" : $line }}</div>
@endforeach
</td>
@if (! $loop->last)<td width="2%"></td>@endif
@endforeach
</tr></table>
<table class="data" repeat_header="1">
<thead><tr><th width="52%">{{ $words['item'] }}</th><th width="12%" class="n">{{ $words['qty'] }}</th><th width="18%" class="n">{{ $words['price'] }}</th><th width="18%" class="n">{{ $words['total'] }}</th></tr></thead>
<tbody>
@foreach ($items as $i)
<tr class="{{ $loop->even ? 'alt' : '' }}"><td><b>{{ $i['title'] }}</b>@if ($i['detail'] ?? null)<br><span class="muted" style="font-size: 8pt;">{{ $i['detail'] }}</span>@endif</td>
<td class="n">{{ $i['qty'] }}</td><td class="n">{{ $brand->format($i['price'], 'money') }}</td><td class="n">{{ $brand->format($i['total'], 'money') }}</td></tr>
@endforeach
</tbody></table>
<table width="100%" style="border-collapse: collapse; page-break-inside: avoid;"><tr>
<td width="50%" style="vertical-align: top; padding-left: 8mm;">@if ($note ?? null)<div class="muted" style="font-size: 9pt;">{{ $note }}</div>@endif
@if ($thanks ?? null)<div style="font-size: 9pt; line-height: 1;">&nbsp;</div><div style="font-family: {{ $brand->headingFont }}; font-size: 13pt; font-weight: bold; color: {{ $c['dark'] }};">{{ $thanks }}</div>@endif</td>
<td width="50%"><table width="100%" style="border-collapse: collapse;">
@foreach ($sums as $s)
@php($strong = $s['strong'] ?? false)
<tr><td style="padding: 1.8mm 3mm; text-align: right; {{ $strong ? "background-color: {$c['soft']}; font-weight: bold; color: {$c['dark']}; font-size: 11.5pt;" : '' }}">{{ $s['label'] }}</td>
<td style="padding: 1.8mm 3mm; text-align: left; white-space: nowrap; {{ $strong ? "background-color: {$c['soft']}; font-weight: bold; color: {$c['dark']}; font-size: 11.5pt;" : '' }}">{{ $brand->money($s['value']) }}</td></tr>
@endforeach
</table></td>
</tr></table>
