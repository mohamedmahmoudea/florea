@extends('admin.layout')
@section('title', 'طلب '.$order->code)
@section('content')
@php
    use App\Enums\OrderStatus;
    use App\Support\Fmt;
    $next = $order->status->next();
    $kinds = \App\Models\Payment::KINDS;
@endphp
<div class="page-head">
  <div>
    <h1><span class="code">{{ $order->code }}</span></h1>
    <p class="lede">{{ $order->source->label() }} · اتسجّل {{ Fmt::date($order->created_at) }}</p>
  </div>
  <div class="actions"><a class="btn btn--sm btn--primary" href="{{ url('/admin/orders/'.$order->id.'/invoice/print') }}">طباعة الفاتورة</a><a class="btn btn--sm" href="{{ url('/admin/orders/'.$order->id.'/invoice') }}">فاتورة PDF</a><a class="btn btn--sm" href="{{ url('/admin/orders') }}">رجوع للطلبات</a></div>
</div>

<section class="card stack" aria-labelledby="h-status">
  <div class="between"><h2 id="h-status">الحالة</h2>
    <span>@include('admin.partials.status-badge', ['status' => $order->status])@if ($order->rush) <span class="badge badge--error">مستعجل</span>@endif</span></div>
  @if ($next)
    <form method="post" action="{{ url('/admin/orders/'.$order->id.'/status') }}" data-ajax>
      @csrf <input type="hidden" name="status" value="{{ $next->value }}">
      <button type="submit" class="btn btn--primary btn--block">انقله لـ «{{ $next->label() }}»</button>
    </form>
    @if ($next === OrderStatus::Collected)<p class="hint">{{ $order->price_pending ? 'حدد سعر الطلب الأول، وبعدها سجّل إنه اتحصّل.' : ($order->balance() > 0 ? 'لما فلوس الطلب توصلك من شركة الشحن. الباقي '.Fmt::money($order->balance()).' هيتسجّل دفعة لوحده.' : 'الطلب مدفوع بالكامل، فمش هيتسجّل عليه دفعة جديدة.') }}</p>@endif
  @endif
  @if ($order->status->canReturn())
    <form method="post" action="{{ url('/admin/orders/'.$order->id.'/status') }}" data-ajax>
      @csrf <input type="hidden" name="status" value="{{ OrderStatus::Returned->value }}">
      <button type="submit" class="btn btn--danger btn--block">مرتجع</button>
    </form>
    <p class="hint">لو الطلب رجع، حتى بعد التسليم والتحصيل. هيخرج من المبيعات والأرباح{{ $order->paid > 0 ? '، والمدفوع هيفضل متسجّل لحد ما تسجّل «استرجاع»' : '' }}.</p>
  @elseif ($order->status->dead() && $order->paid > 0)
    <p class="hint">داخل من الطلب ده {{ Fmt::money((int) $order->paid) }}. لو رجّعتهم للعميل، سجّلهم «استرجاع» من «سجّل دفعة».</p>
  @endif
  <form method="post" action="{{ url('/admin/orders/'.$order->id.'/status') }}" data-ajax class="status-any">
    @csrf
    <div class="field"><label for="status-any">أو غيّر لأي حالة</label>
      <select id="status-any" name="status">@foreach (OrderStatus::cases() as $s)<option value="{{ $s->value }}" @selected($order->status === $s)>{{ $s->label() }}</option>@endforeach</select></div>
    <div class="field"><label for="status-note">ملاحظة (اختياري)</label><input type="text" id="status-note" name="note" maxlength="255"></div>
    <button type="submit" class="btn btn--sm">غيّر الحالة</button>
  </form>
</section>

<section class="card stack" aria-labelledby="h-money">
  <h2 id="h-money">الفلوس</h2>
  @if ($order->price_pending)<p><span class="badge badge--cream">السعر لسه هيتحدد</span> <span class="muted">فيه بند سعره لسه ماتحددش.</span></p>@endif
  <dl class="kv">
    <div><dt>المنتجات</dt><dd>{{ Fmt::money((int) $order->items_total) }}</dd></div>
    @if ($order->shipping_fee > 0)<div><dt>الشحن</dt><dd>{{ Fmt::money($order->shipping_fee) }}</dd></div>@endif
    @if ($order->discount > 0)<div><dt>خصم</dt><dd>− {{ Fmt::money($order->discount) }}</dd></div>@endif
    @if ($order->familyRedemption)<div><dt>عائلة المتاجر <small class="muted">كود من {{ \App\Services\Family\FamilyShops::name($order->familyRedemption->iss) }}</small></dt><dd>{{ $order->family_discount > 0 ? '− '.Fmt::money($order->family_discount) : 'هدية العائلة: '.$order->familyRedemption->gift_label }}</dd></div>@endif
    @if ($order->monthly_discount > 0)<div><dt>كود الخصم الشهري <small class="muted">{{ $order->monthly_code }} · شهر {{ \App\Support\MonthlyCode::name((string) $order->monthly_month) }}</small></dt><dd>− {{ Fmt::money($order->monthly_discount) }}</dd></div>@endif
    <div class="kv__total"><dt>الإجمالي</dt><dd>{{ $order->price_pending ? 'لسه' : Fmt::money($order->total()) }}</dd></div>
    <div><dt>المدفوع</dt><dd>{{ Fmt::money((int) $order->paid) }}</dd></div>
    <div><dt>الباقي</dt><dd>{{ $order->price_pending ? 'لسه هيتحدد' : Fmt::money(max(0, $order->balance())) }}</dd></div>
    <div><dt>العربون المطلوب</dt><dd>{{ $order->deposit_due > 0 ? Fmt::money($order->deposit_due) : 'لسه' }}</dd></div>
  </dl>
  @if ($order->overpaid() > 0)<p class="form-error" role="status">المدفوع أكتر من الإجمالي بـ {{ Fmt::money($order->overpaid()) }}.</p>@endif

  @if ($order->payments->isNotEmpty())
    <ul class="plain" aria-label="الدفعات">
      @foreach ($order->payments as $p)
        <li class="pay"><span><strong>{{ $p->kind === 'refund' ? '− ' : '' }}{{ Fmt::money($p->amount) }}</strong> · {{ $kinds[$p->kind] ?? $p->kind }} · {{ $p->method }}</span><span class="muted">{{ Fmt::date($p->paid_at) }}@if ($p->note) · {{ $p->note }}@endif</span></li>
      @endforeach
    </ul>
  @endif

  <details class="pay-form">
    <summary class="btn btn--sm">+ سجّل دفعة</summary>
    <form method="post" action="{{ url('/admin/orders/'.$order->id.'/payments') }}" data-ajax class="stack" style="margin-top:14px">
      @csrf
      <div class="row row--2">
        <div class="field"><label for="p-amount">المبلغ (جنيه)</label><input type="number" id="p-amount" name="amount" min="1" max="1000000" step="1" inputmode="numeric" value="{{ $order->deposit_due > 0 && $order->paid < $order->deposit_due ? $order->deposit_due - $order->paid : '' }}" required></div>
        <div class="field"><label for="p-kind">النوع</label>
          <select id="p-kind" name="kind">@foreach ($kinds as $k => $l)<option value="{{ $k }}" @selected($k === ($order->paid > 0 ? 'balance' : 'deposit'))>{{ $l }}</option>@endforeach</select></div>
      </div>
      <div class="row row--2">
        <div class="field"><label for="p-method">اتدفعت إزاي</label><input type="text" id="p-method" name="method" list="p-methods" maxlength="40" placeholder="فودافون كاش" required>
          <datalist id="p-methods"><option value="فودافون كاش"><option value="إنستاباي"><option value="كاش"><option value="تحويل بنكي"></datalist></div>
        <div class="field"><label for="p-date">تاريخ الدفع</label><input type="date" id="p-date" name="paid_at" value="{{ now()->toDateString() }}"></div>
      </div>
      <div class="field"><label for="p-note">ملاحظة (اختياري)</label><input type="text" id="p-note" name="note" maxlength="255"></div>
      <button type="submit" class="btn btn--primary btn--block">سجّل الدفعة</button>
    </form>
  </details>
</section>

<section class="card stack" aria-labelledby="h-items">
  <div class="between"><h2 id="h-items">اللي في الطلب</h2>
    @if (! $editRefusal)<button type="button" class="btn btn--sm" data-item-add>+ ضيف منتج</button>@endif</div>
  @if ($editRefusal)<p class="hint">{{ $editRefusal }}</p>@endif
  @foreach ($order->items as $it)
    <article class="oitem">
      <header><strong>{{ $it->name_snapshot }}</strong><bdi class="muted">× {{ Fmt::num($it->qty) }}</bdi></header>
      @if ($it->kind === 'custom' && ! empty($it->spec['text']))<p>{{ $it->spec['text'] }}</p>@endif
      @if ($it->size)<p><span class="muted">المقاس:</span> {{ $it->sizeLine() }}</p>@endif
      @if ($it->sizeNotes() !== '')<p><span class="muted">ملاحظات المقاس:</span> {{ $it->sizeNotes() }}</p>@endif
      @if (! empty($it->colors))<p><span class="muted">الألوان:</span> {{ $it->colors }}</p>@endif
      @if (! empty($it->spec['colors']))<p><span class="muted">الألوان:</span> {{ implode('، ', $it->spec['colors']) }}</p>@endif
      @if (! empty($it->spec['occ']))<p><span class="muted">المناسبة:</span> {{ $it->spec['occ'] }}</p>@endif
      @if (! empty($it->card_text))<p><span class="muted">كلام الكارت:</span> «{{ $it->card_text }}»</p>@endif
      @if ($it->photo_path)<p><a class="btn btn--sm" href="{{ url('/admin/orders/'.$order->id.'/items/'.$it->id.'/photo') }}" target="_blank" rel="noopener">افتح صورة البرواز</a></p>@endif
      <p class="oitem__price">
        @if ($it->unit_price === null)<span class="badge badge--cream">السعر لسه هيتحدد</span>
        @else <bdi>{{ Fmt::money($it->unit_price) }}</bdi> للواحدة · <strong><bdi>{{ Fmt::money($it->unit_price * $it->qty) }}</bdi></strong>@endif
      </p>
      @if (! $editRefusal)
        <div class="oitem__acts">
          <button type="button" class="btn btn--sm" data-item-replace="{{ $it->id }}">بدّل المنتج</button>
          @if ($order->items->count() > 1)<button type="button" class="btn btn--sm btn--danger" data-item-remove="{{ $it->id }}">شيله من الطلب</button>@endif
        </div>
      @endif
      @include('admin.orders.partials.item-form', ['order' => $order, 'it' => $it])
    </article>
  @endforeach
</section>

<section class="card stack" aria-labelledby="h-cust">
  <div class="between"><h2 id="h-cust">العميل</h2>
    @if ($wa)<a class="btn btn--sm btn--primary" href="{{ $wa }}" target="_blank" rel="noopener">كلّمه واتساب</a>@endif</div>
  <dl class="kv">
    <div><dt>الاسم</dt><dd>{{ $order->customer_name }}</dd></div>
    <div><dt>التليفون</dt><dd><bdi class="code">{{ $order->phone }}</bdi></dd></div>
    @if ($order->email)<div><dt>الإيميل</dt><dd><bdi class="code">{{ $order->email }}</bdi>@if ($mails->isNotEmpty())<br><small class="muted">{{ $mails->map(fn ($m) => (\App\Mail\ShopMails::MAILS[$m->key]['label'] ?? $m->key).($m->status === 'sent' ? ' ✓' : ' (ماوصلش)'))->implode('، ') }}</small>@endif</dd></div>@endif
    <div><dt>المحافظة</dt><dd>{{ $order->governorate }}</dd></div>
    <div><dt>العنوان</dt><dd>{{ $order->address ?: 'مفيش عنوان متسجّل' }}</dd></div>
    @if ($order->map_url)<div><dt>المكان</dt><dd><a class="btn btn--sm" href="{{ $order->map_url }}" target="_blank" rel="noopener noreferrer">افتحه على خرائط جوجل</a></dd></div>@endif
    <div><dt>تاريخ التسليم</dt><dd>{{ Fmt::date($order->due_date) }}@if ($order->wanted_date) <span class="muted">(العميلة طلبت {{ Fmt::date($order->wanted_date) }})</span>@endif</dd></div>
    @if ($order->notes)<div><dt>ملاحظات</dt><dd>{{ $order->notes }}</dd></div>@endif
  </dl>
</section>

@include('admin.orders.partials.edit-form', ['order' => $order])
@if (! $editRefusal)@include('admin.orders.partials.item-dialog')@endif

<section class="card stack" aria-labelledby="h-ev">
  <h2 id="h-ev">اللي حصل في الطلب</h2>
  <ol class="timeline">
    @foreach ($events as $e)
      <li><span class="badge badge--{{ $e->status->tone() }}">{{ $e->status->label() }}</span>
        <span>{{ $e->note }}</span>
        <small class="muted">{{ Fmt::date($e->at) }} · {{ Fmt::digits($e->at->format('H:i')) }}@if ($e->user) · {{ $e->user->name }}@endif</small></li>
    @endforeach
  </ol>
</section>

<div class="actions" style="margin-top:20px"><button type="button" class="btn btn--danger" data-open-dlg="delete-dlg">حذف الطلب</button></div>
@include('admin.orders.partials.delete-dialog')
@endsection
