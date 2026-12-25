{{-- «حذف الطلب»: what goes with it, what stays, and why. Opened by [data-open-dlg="delete-dlg"] (admin.js). $order withMoney() --}}
@push('dialogs')
<dialog class="dlg" id="delete-dlg" aria-labelledby="del-title">
  <form method="post" action="{{ url('/admin/orders/'.$order->id) }}" data-ajax>
    @csrf @method('DELETE')
    <h2 id="del-title" tabindex="-1">حذف الطلب <span class="code">{{ $order->code }}</span>؟</h2>
    <p>طلب {{ $order->customer_name }}، وحالته «{{ $order->status->label() }}». هيتشال من الطلبات والمبيعات والأرباح والتقارير، ومن صفحة العميل، ومينفعش التراجع بعد الحذف.</p>
    @if ($order->paid > 0)<p class="dlg-note">الطلب ده داخل منه {{ \App\Support\Fmt::money((int) $order->paid) }}، وهيخرجوا من حساباتك.</p>@endif
    <p class="hint">هيفضل منه سطر في «الطلبات المحذوفة»: مين حذفه وإمتى وليه وكان داخل منه كام.</p>
    <div class="field"><label for="del-reason">سبب الحذف (اختياري)</label><input type="text" id="del-reason" name="reason" maxlength="255" placeholder="مثال: طلب متكرر"></div>
    <div class="dlg-acts dlg-acts--two">
      <button type="submit" class="btn btn--danger">حذف الطلب</button>
      <button type="button" class="btn" data-close>إلغاء</button>
    </div>
  </form>
</dialog>
@endpush
