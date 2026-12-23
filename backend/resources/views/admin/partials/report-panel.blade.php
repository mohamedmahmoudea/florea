{{--
  The «تقرير» button of a list page and its window: the period, then PDF or Excel. The page's own filters go with it.
  $action: the report's path · $title · $filters: query key => value, as the page reads them · $lines: the same filters in words
  ([label, value]) · $period: the period to start on, or false when the page has none · $class: for the button · $live: ids of fields typed on the page after it loaded, query key => id
--}}
@php
    use App\Reports\Period;
    $period ??= Period::DEFAULT;
    $filters ??= [];
    $lines ??= [];
@endphp
<button type="button" class="btn {{ $class ?? '' }}" data-report-open><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5M10 13h6M10 17h6"/></svg>تقرير</button>
@push('dialogs')
<dialog class="dlg" id="report" aria-labelledby="r-title">
  <form method="get" action="{{ url($action) }}" data-report-form data-live='@json($live ?? (object) [])'>
    <h2 id="r-title">{{ $title }}</h2>
    @foreach (array_filter($filters) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
    @if ($period !== false)@include('admin.partials.period-fields', ['period' => Period::of($period)])@endif
    <p class="dlg-note" data-report-filters @if (empty($lines)) hidden @endif>الفلتر اللي على الصفحة داخل في التقرير: <b data-text>{{ collect($lines)->map(fn ($l) => $l[0].' '.$l[1])->implode('، ') }}</b></p>
    @include('admin.partials.paper-field')
    <p class="form-error" data-report-error role="alert" hidden></p>
    <div class="dlg-acts report-acts">
      <button type="submit" class="btn btn--primary" name="format" value="pdf">PDF</button>
      <button type="submit" class="btn btn--primary" name="format" value="xlsx">Excel</button>
      <button type="button" class="btn" data-close>إلغاء</button>
    </div>
    <p class="hint" data-report-wait role="status" hidden>بنجهّز الملف، وهينزل لوحده كمان ثواني.</p>
  </form>
</dialog>
@endpush
@push('scripts')
<script src="{{ url('admin/paper.js') }}?v={{ filemtime(public_path('admin/paper.js')) }}" defer></script>
<script src="{{ url('admin/report.js') }}?v={{ filemtime(public_path('admin/report.js')) }}" defer></script>
@endpush
