{{-- The paper of a report's PDF, inside its form. It changes the PDF only (admin/report.js leaves it out of an Excel). --}}
@php $paper = \App\Reports\Kit\Paper::asked(\App\Reports\Kit\Paper::REPORT); @endphp
<div class="paper">
  <b>مقاس ورق الـ PDF</b>
  @include('admin.partials.papers', ['papers' => \App\Reports\Kit\Paper::REPORT, 'paper' => $paper, 'key' => 'florea.report-paper'])
  <p class="hint" data-paper-a3 @if ($paper !== 'a3') hidden @endif>A3 فيه كل الأعمدة، زي ملف Excel.</p>
</div>
