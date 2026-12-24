{{-- «كود الخصم الشهري» has two lists, each with pages of its own. $list: a paginator --}}
@if ($list->hasPages())
  <nav class="pager" aria-label="الصفحات">
    @if ($list->previousPageUrl())<a class="btn btn--sm" href="{{ $list->previousPageUrl() }}" rel="prev">السابق</a>@endif
    <span class="muted">صفحة {{ \App\Support\Fmt::num($list->currentPage()) }} من {{ \App\Support\Fmt::num($list->lastPage()) }}</span>
    @if ($list->nextPageUrl())<a class="btn btn--sm" href="{{ $list->nextPageUrl() }}" rel="next">التالي</a>@endif
  </nav>
@endif
