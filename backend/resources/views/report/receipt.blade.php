{{-- The invoice on a receipt roll: the arrays of report/invoice.blade.php, in black only (a thermal head has no other colour). --}}
@php($rule = 'border-bottom: 0.25mm dashed #000;')
<div style="text-align: center; font-family: {{ $brand->headingFont }}; font-size: 16pt; font-weight: bold; line-height: 1.5;">{{ $brand->name }}</div>
<div style="text-align: center; font-size: 11pt; font-weight: bold;">{{ $title }}</div>
@foreach ($lines as $line)<div style="text-align: center; font-size: 8.5pt;">{{ $line }}</div>@endforeach
<div style="{{ $rule }} font-size: 4pt;">&nbsp;</div>
@foreach ($parties as $p)
<div style="font-size: 9.5pt; font-weight: bold; padding-top: 1mm;">{{ $p['title'] }}</div>
@foreach (array_filter($p['lines']) as $line)
<div style="font-size: 9pt;">{{ is_array($line) ? "\u{200E}".$line[0]."\u{200E}" : $line }}</div>
@endforeach
@endforeach
<div style="{{ $rule }} font-size: 4pt;">&nbsp;</div>
@foreach ($items as $i){{-- no colspan: mPDF stops on one when its tables are packed --}}
<div style="padding-top: 1.2mm; font-size: 9.5pt; font-weight: bold;">{{ $i['title'] }}</div>
@if ($i['detail'] ?? null)<div style="font-size: 8.5pt;">{{ $i['detail'] }}</div>@endif
<table width="100%" style="border-collapse: collapse;"><tr><td style="padding: 0 0 1.2mm; font-size: 9pt; text-align: right; {{ $rule }}">{{ $i['qty'] }} × {{ $brand->format($i['price'], 'money') }}</td><td style="padding: 0 0 1.2mm; font-size: 9pt; text-align: left; white-space: nowrap; {{ $rule }}">{{ $brand->format($i['total'], 'money') }}</td></tr></table>
@endforeach
<table width="100%" style="border-collapse: collapse;">
@foreach ($sums as $s)
@php($strong = $s['strong'] ?? false)
<tr><td style="padding: 0.8mm 0; text-align: right; {{ $strong ? 'font-size: 11pt; font-weight: bold;' : 'font-size: 9pt;' }}">{{ $s['label'] }}</td><td style="padding: 0.8mm 0; text-align: left; white-space: nowrap; {{ $strong ? 'font-size: 11pt; font-weight: bold;' : 'font-size: 9pt;' }}">{{ $brand->money($s['value']) }}</td></tr>
@endforeach
</table>
@if ($note ?? null)<div style="font-size: 8.5pt; padding-top: 1.5mm;">{{ $note }}</div>@endif
@if ($thanks ?? null)<div style="text-align: center; font-size: 10pt; font-weight: bold; padding-top: 2mm;">{{ $thanks }}</div>@endif
