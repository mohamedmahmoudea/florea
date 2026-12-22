{{-- «طباعة الفاتورة»: the arrays of App\Reports\OrderInvoice::data, the same the PDF prints. Never the cost or the shop's notes.
     The paper is chosen here and remembered (admin/paper.js); A5 until one is chosen, as in the sister shops; an unknown ?paper= is A4, as in the PDF. --}}
@php
    use App\Reports\Kit\Paper;
    $paper = request()->has('paper') ? Paper::asked(Paper::INVOICE) : 'a5';
    $roll = Paper::roll($paper);
@endphp
<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title>فاتورة {{ $order->code }} — {{ $brand->name }}</title>
<link rel="stylesheet" href="{{ url('admin/admin.css') }}?v={{ filemtime(public_path('admin/admin.css')) }}">
<style>
  .bar{position:sticky;top:0;z-index:10;display:flex;flex-wrap:wrap;align-items:center;gap:8px;padding:10px 12px;background:var(--paper);border-bottom:2px dashed var(--line)}
  .bar .papers{margin-inline-start:auto}
  .bar .papers span{padding-inline:12px}
  .sheet{width:calc(100% - 24px);margin:16px auto;padding:16px;background:#fff;overflow-wrap:anywhere}
  .sheet--a4{max-width:210mm}
  .sheet--a5{max-width:148mm;font-size:14px}
  .sheet header{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:12px}
  .shop{display:none}
  .parties{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:14px;font-size:14px}
  .parties>div{border-radius:8px;padding:8px 10px;background:var(--paper)}
  .sheet table{width:100%;border-collapse:collapse;font-size:14px;margin-bottom:12px}
  .sheet th,.sheet td{padding:6px 4px;border-bottom:1px solid var(--line);text-align:right;vertical-align:top}
  .sheet .n{text-align:left;white-space:nowrap;overflow-wrap:normal}
  .sheet .sums{margin-inline-start:auto;max-width:320px}
  .sheet .sums td{border-bottom:0}
  .sums .strong td{font-weight:700;background:var(--blush)}
  .thanks{margin-top:8px;font-weight:700;color:var(--plum)}
  /* a receipt printer has one colour and burns a dark block: black words only */
  .sheet--roll{padding:3mm;font-size:12px;line-height:1.5}
  .sheet--r80{width:80mm}
  .sheet--r58{width:58mm;font-size:10px}
  .sheet--roll,.sheet--roll *{color:#000 !important;background:none !important;border-color:#000 !important;box-shadow:none !important}
  .sheet--roll{background:#fff !important}
  .sheet--roll header{display:block;text-align:center;border-bottom:1px solid;padding-bottom:2mm;margin-bottom:2mm}
  .sheet--roll .shop{display:block;font-size:1.35em;font-weight:700}
  .sheet--roll h1{font-size:1.1em;margin:0}
  .sheet--roll .parties{display:block;font-size:1em;margin:0 0 2mm}
  .sheet--roll .parties>div{border-radius:0;padding:0 0 1.5mm}
  .sheet--roll table{font-size:1em;margin-bottom:2mm}
  .sheet--roll th,.sheet--roll td{padding:1mm .5mm;border-bottom:1px dashed}
  .sheet--roll small,.sheet--roll .muted{font-size:.9em}
  .sheet--roll .col-price{display:none}
  .sheet--roll .sums{max-width:none}
  .sheet--roll .thanks{text-align:center;margin:0}
  @media screen and (max-width:560px){.parties{font-size:13px}}
  @media (max-width:560px){.bar .papers{order:9;width:100%}.bar .btn--primary{margin-inline-start:auto}}
  @media print{
    .bar{display:none}
    html,body{background:#fff !important;min-height:0}
    .sheet{width:auto;max-width:none;margin:0;padding:0}
    .sheet--roll{padding:3mm}
    .sheet--r80{width:80mm}.sheet--r58{width:58mm}
    .sheet tr,.sums{break-inside:avoid}
    .sheet *{-webkit-print-color-adjust:exact;print-color-adjust:exact}
  }
</style>
<style id="page-size">@page{ {{ $roll ? 'size:'.$roll.'mm 297mm;margin:0' : 'size:'.strtoupper($paper).';margin:'.($paper === 'a4' ? 12 : 8).'mm' }} }</style>
<script src="{{ url('admin/paper.js') }}?v={{ filemtime(public_path('admin/paper.js')) }}" defer></script>
</head>
<body>
<nav class="bar" aria-label="أدوات الفاتورة">
  <a class="btn btn--sm" href="{{ url('/admin/orders/'.$order->id) }}">رجوع للطلب</a>
  @include('admin.partials.papers', ['papers' => Paper::INVOICE, 'paper' => $paper, 'key' => 'florea.invoice-paper'])
  <button type="button" class="btn btn--sm btn--primary" onclick="window.print()" title="فتح نافذة الطباعة">طباعة</button>
  <a class="btn btn--sm" href="{{ url('/admin/orders/'.$order->id.'/invoice') }}?paper={{ $paper }}" data-invoice-pdf="{{ url('/admin/orders/'.$order->id.'/invoice') }}" title="تنزيل الفاتورة PDF بنفس مقاس الورق">PDF</a>
</nav>
<main @class(['sheet', 'sheet--'.$paper, 'sheet--roll' => $roll]) data-invoice>
  <header>
    <p class="shop">{{ $brand->name }}</p>
    <h1>فاتورة</h1>
    <div><bdi dir="ltr">{{ $order->code }}</bdi><br>بتاريخ <bdi dir="ltr">{{ $order->created_at->format('Y/m/d') }}</bdi></div>
  </header>
  <div class="parties">
    @foreach ($parties as $p)
      <div><strong>{{ $p['title'] }}</strong>
        @foreach (array_filter($p['lines']) as $line)
          <div>@if (is_array($line))<bdi dir="ltr">{{ $line[0] }}</bdi>@else{{ $line }}@endif</div>
        @endforeach
      </div>
    @endforeach
  </div>
  <table>
    <thead><tr><th>{{ $words['item'] }}</th><th class="n">{{ $words['qty'] }}</th><th class="n col-price">{{ $words['price'] }}</th><th class="n">{{ $words['total'] }}</th></tr></thead>
    <tbody>
      @foreach ($items as $i)
        <tr><td><strong>{{ $i['title'] }}</strong>@if ($i['detail'])<br><small class="muted">{{ $i['detail'] }}</small>@endif</td>
          <td class="n">{{ $i['qty'] }}</td><td class="n col-price">{{ $brand->format($i['price'], 'money') }}</td><td class="n">{{ $brand->format($i['total'], 'money') }}</td></tr>
      @endforeach
    </tbody>
  </table>
  <table class="sums">
    @foreach ($sums as $s)
      <tr @class(['strong' => $s['strong'] ?? false])><td>{{ $s['label'] }}</td><td class="n">{{ $brand->money($s['value']) }}</td></tr>
    @endforeach
  </table>
  @if ($note)<p class="muted">{{ $note }}</p>@endif
  @if ($thanks)<p class="thanks">{{ $thanks }}</p>@endif
</main>
</body>
</html>
