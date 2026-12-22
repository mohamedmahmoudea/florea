@php($c = $brand->colors)
body { font-family: naskh; color: {{ $c['ink'] }}; line-height: 1.45; }
h1, h2, .num-big, .head-title { font-family: {{ $brand->headingFont }}; }
h2 { font-size: 13.5pt; color: {{ $c['dark'] }}; margin: 0 0 2mm; padding: 0; font-weight: bold; }
.muted { color: {{ $c['muted'] }}; }
.band { background-color: {{ $c['dark'] }}; width: 100%; border-collapse: collapse; }
.band td { padding: 0 12mm; vertical-align: middle; border: 0.2mm solid {{ $c['dark'] }}; }
.head-title { color: {{ $c['on_dark'] }}; font-size: 21pt; font-weight: bold; line-height: 1.25; }
.head-line { color: {{ $c['on_dark'] }}; font-size: 10pt; }
.slim { border-collapse: collapse; }
.slim td { font-size: 8.5pt; color: {{ $c['muted'] }}; padding: 7mm 0 2mm; border-bottom: 0.2mm {{ $brand->rule }} {{ $c['line'] }}; }
.foot td { font-size: 8pt; color: {{ $c['muted'] }}; padding-top: 1.6mm; }
.figures { width: 100%; border-collapse: separate; border-spacing: 2mm 2mm; margin: 0 -2mm 3mm; }
.figures td { background-color: {{ $c['paper'] }}; padding: 2.6mm 3.2mm; vertical-align: top; }
.figures .blank { background-color: transparent; }
.figures .label { font-size: 8.5pt; color: {{ $c['muted'] }}; }
.num-big { font-size: 15pt; line-height: 1.75; font-weight: bold; color: {{ $c['dark'] }}; }
.hint { font-size: 7.6pt; color: {{ $c['muted'] }}; }
.good { color: {{ $c['good'] }}; } .bad { color: {{ $c['bad'] }}; }
.filters { font-size: 8.8pt; margin: 0 0 3mm; color: {{ $c['ink'] }}; }
.chart { margin: 0 0 5mm; page-break-inside: avoid; }
table.data { width: 100%; border-collapse: collapse; margin-bottom: 6mm; overflow: wrap; }
table.data td.code { font-size: 8.2pt; }
table.data th { background-color: {{ $c['dark'] }}; border: 0.2mm solid {{ $c['dark'] }}; /* its own colour: closes the hairlines between cells */ color: {{ $c['on_dark'] }}; font-size: 8.8pt; font-weight: bold; padding: 2mm 1.8mm; text-align: right; vertical-align: middle; }
table.data td { font-size: 8.6pt; padding: 1.7mm 1.6mm; border-bottom: 0.15mm solid {{ $c['line'] }}; vertical-align: middle; text-align: right; }
table.data tr.alt td { background-color: {{ $c['paper'] }}; }
table.data .n { text-align: left; white-space: nowrap; }
table.data .code { text-align: right; white-space: nowrap; }
table.data tr.total td { background-color: {{ $c['soft'] }}; color: {{ $c['dark'] }}; font-weight: bold; border: 0.2mm solid {{ $c['soft'] }}; }
.note { font-size: 8.4pt; color: {{ $c['muted'] }}; margin: 0 0 1mm; }
.empty { text-align: center; padding: 10mm; color: {{ $c['muted'] }}; background-color: {{ $c['paper'] }}; }
