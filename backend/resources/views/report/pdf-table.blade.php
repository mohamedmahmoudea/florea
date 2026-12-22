@php($C = \App\Reports\Kit\Column::class)
<h2>{{ $section->title }} <span class="muted" style="font-size: 9pt; font-weight: normal;">({{ number_format($count) }})</span></h2>
@if ($section->note)<p class="note">{{ $section->note }}</p>@endif
@if ($count === 0)
<div class="empty">{{ $brand->label('empty') }}</div>
@else
<table class="data" repeat_header="1">
<thead><tr>@foreach ($columns as $c)<th width="{{ round($c->width / $span * 100, 2) }}%" class="{{ $c->isNumber() ? 'n' : '' }}">{{ $c->label }}</th>@endforeach</tr></thead>
<tbody>
@foreach ($rows as $row)
<tr class="{{ $loop->even ? 'alt' : '' }}">@foreach ($columns as $c)<td class="{{ $c->isNumber() ? 'n' : ($c->type === $C::CODE || $c->type === $C::DATE ? 'code' : '') }}">{{ $brand->format($c->shown($row[$c->key] ?? null), $c->type) }}</td>@endforeach</tr>
@endforeach
@if ($totals !== [])
<tr class="total">@foreach ($columns as $c)<td class="{{ $c->isNumber() ? 'n' : '' }}">{{ $loop->first ? $brand->label('total') : (array_key_exists($c->key, $totals) ? $brand->format($totals[$c->key], $c->type) : '') }}</td>@endforeach</tr>
@endif
</tbody>
</table>
@if ($cut)<p class="note"><b>{{ str_replace([':max', ':count'], [number_format($max), number_format($count)], $brand->label('cut')) }}</b></p>@endif
@endif
