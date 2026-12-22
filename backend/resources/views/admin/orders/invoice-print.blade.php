{{-- «طباعة الفاتورة»: the arrays of App\Reports\OrderInvoice::data, the same the PDF prints. Never the cost or the shop's notes. --}}
<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title>فاتورة {{ $order->code }} — {{ $brand->name }}</title>
<link rel="stylesheet" href="{{ url('admin/admin.css') }}?v={{ filemtime(public_path('admin/admin.css')) }}">
<style>
  .bar{position:sticky;top:0;z-index:10;display:flex;justify-content:space-between;gap:10px;padding:10px 16px;background:var(--paper);border-bottom:2px dashed var(--line)}
  .sheet{max-width:640px;margin:16px auto;padding:16px;background:#fff;overflow-wrap:anywhere}
  .sheet header{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:12px}
  .parties{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:14px;font-size:14px}
  .parties>div{border:1px solid var(--line);border-radius:8px;padding:8px 10px}
  .sheet table{width:100%;border-collapse:collapse;font-size:14px;margin-bottom:12px}
  .sheet th,.sheet td{padding:6px 4px;border-bottom:1px solid var(--line);text-align:right;vertical-align:top}
  .sheet .n{text-align:left;white-space:nowrap;overflow-wrap:normal}
  .sums{margin-inline-start:auto;max-width:320px}
  .sums .strong td{font-weight:700;background:var(--blush)}
  .thanks{margin-top:8px;font-weight:700;color:var(--plum)}
  @page{margin:10mm}
  @media print{
    .bar{display:none}
    body{background:#fff;min-height:0}
    .sheet{max-width:none;margin:0;padding:0}
    .sheet tr,.sums{break-inside:avoid}
    .sheet *{-webkit-print-color-adjust:exact;print-color-adjust:exact}
  }
</style>
</head>
<body>
<nav class="bar" aria-label="أدوات الفاتورة">
  <a class="btn btn--sm" href="{{ url('/admin/orders/'.$order->id) }}">رجوع للطلب</a>
  <button type="button" class="btn btn--sm btn--primary" onclick="window.print()">طباعة</button>
</nav>
<main class="sheet">
  <header>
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
    <thead><tr><th>{{ $words['item'] }}</th><th class="n">{{ $words['qty'] }}</th><th class="n">{{ $words['price'] }}</th><th class="n">{{ $words['total'] }}</th></tr></thead>
    <tbody>
      @foreach ($items as $i)
        <tr><td><strong>{{ $i['title'] }}</strong>@if ($i['detail'])<br><small class="muted">{{ $i['detail'] }}</small>@endif</td>
          <td class="n">{{ $i['qty'] }}</td><td class="n">{{ $brand->format($i['price'], 'money') }}</td><td class="n">{{ $brand->format($i['total'], 'money') }}</td></tr>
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
