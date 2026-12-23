{{-- The bell (App\Support\Notices, admin.js): once in the phone's top bar, once in the desktop's sidebar; one of them shows. $id: keeps the two apart --}}
<div class="bell" data-bell data-url="{{ url('/admin/notices') }}">
  <button type="button" class="bell__btn" aria-label="الإشعارات" aria-expanded="false" aria-controls="{{ $id }}" data-bell-open><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 16v-5a6 6 0 0 1 12 0v5l1.500 2h-15z"/><path d="M10 21h4"/></svg><span class="tab-badge" data-badge="notices" aria-hidden="true" hidden></span></button>
  <section class="bell__pop" id="{{ $id }}" aria-label="الإشعارات" hidden>
    <div class="between"><h2>الإشعارات</h2><button type="button" class="linkish" data-bell-read hidden>قريت الكل</button></div>
    <div data-bell-list aria-live="polite"></div>
  </section>
</div>
