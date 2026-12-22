<?php

namespace App\Reports\Kit;

use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\HTMLParserMode;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * The shop's letterhead on the paper that was asked for (Paper): reports, turned on their side when the table is wide, and invoices.
 * Made on the server, so it looks the same from every phone and browser.
 */
final class PdfFile
{
    /** A table longer than this is cut in the PDF with a line that says so; the Excel file always has every row. */
    public const MAX_ROWS = 1500;

    /** An A3 page has every column of the Excel file, and 1500 such rows need more memory than a report is given (Download). */
    public const MAX_ROWS_A3 = 800;

    /** How wide a table may be (its columns' widths added up) before the page is turned on its side. */
    private const UPRIGHT = ['a3' => 175, 'a4' => 122, 'a5' => 84];

    private Brand $brand;

    /** What the letters and the letterhead of an A4 page are multiplied by. */
    private float $scale = 1;

    public function __construct()
    {
        $this->brand = Brand::current();
    }

    public function report(Report $report, ?string $paper = null): string
    {
        $paper ??= Paper::asked(Paper::REPORT);
        $all = $paper === 'a3';
        $wide = collect($report->sections)->contains(
            fn (Section $s) => array_sum(array_map(fn (Column $c) => $c->width, $this->columns($s, $all))) > self::UPRIGHT[$paper]
        );
        $pdf = $this->open($paper, $wide, $report->title);
        $this->letterhead($pdf, 'report.pdf-header', ['title' => $report->title, 'lines' => [$report->period]]);

        $this->html($pdf, view('report.pdf-intro', ['report' => $report, 'brand' => $this->brand])->render());
        foreach ($report->sections as $section) {
            $this->section($pdf, $section, $all);
        }
        if ($report->notes !== []) {
            $this->html($pdf, view('report.pdf-notes', ['notes' => $report->notes, 'brand' => $this->brand])->render());
        }

        return $this->save($pdf);
    }

    /** @param  array<string, mixed>  $data  the arrays listed at the top of resources/views/report/invoice.blade.php */
    public function invoice(string $title, array $lines, array $data, ?string $paper = null): string
    {
        $paper ??= Paper::asked(Paper::INVOICE);
        if ($roll = Paper::roll($paper)) {
            return $this->receipt($roll, $title, $lines, $data);
        }
        $pdf = $this->open($paper, false, $title);
        $this->letterhead($pdf, 'report.pdf-header', ['title' => $title, 'lines' => $lines]);
        $this->html($pdf, view('report.invoice', $data + ['brand' => $this->brand])->render());

        return $this->save($pdf);
    }

    /** A roll has no page height: the first pass finds where the receipt ends, and the second is cut there. */
    private function receipt(int $width, string $title, array $lines, array $data): string
    {
        $this->scale = $width < 80 ? 0.82 : 1;
        $html = view('report.receipt', $data + ['title' => $title, 'lines' => $lines, 'brand' => $this->brand])->render();
        $make = function (float $height) use ($width, $title, $html): Mpdf {
            $pdf = $this->mpdf($title, ['format' => [$width, $height], 'margin_left' => 4, 'margin_right' => 4, 'margin_top' => 4, 'margin_bottom' => 4]);
            $pdf->WriteHTML('body, div, td { color: #000; }', HTMLParserMode::HEADER_CSS);
            $this->html($pdf, $html);

            return $pdf;
        };
        $long = $make(2000);
        if ($long->page > 1) {
            return $this->save($long);
        }

        return $this->save($make(max($width + 1, ceil($long->y) + 8)));
    }

    private function open(string $paper, bool $landscape, string $title): Mpdf
    {
        $this->scale = $paper === 'a5' ? 0.8 : 1;

        return $this->mpdf($title, [
            'format' => strtoupper($paper).($landscape ? '-L' : ''),
            'margin_left' => 12 * $this->scale, 'margin_right' => 12 * $this->scale, 'margin_top' => 24, 'margin_bottom' => 18,
            'margin_header' => 0, 'margin_footer' => 7,
        ]);
    }

    /** @param  array<string, mixed>  $page  its size and margins */
    private function mpdf(string $title, array $page): Mpdf
    {
        $temp = storage_path('framework/cache/mpdf-2'); // a new number whenever resources/report/fonts change: mPDF keeps what it read of the old ones
        if (! is_dir($temp)) {
            mkdir($temp, 0700, true);
        }

        $pdf = new Mpdf([
            'mode' => 'utf-8',
            'tempDir' => $temp,
            'fontDir' => array_merge((new ConfigVariables)->getDefaults()['fontDir'], [resource_path('report/fonts')]),
            'fontdata' => (new FontVariables)->getDefaults()['fontdata'] + [
                'naskh' => ['R' => 'NotoNaskhArabic-Regular.ttf', 'B' => 'NotoNaskhArabic-Bold.ttf', 'useOTL' => 0xFF],
                'amiri' => ['R' => 'Amiri-Regular.ttf', 'B' => 'Amiri-Bold.ttf', 'useOTL' => 0xFF],
            ],
            'default_font' => 'naskh',
            'default_font_size' => 9.5 * $this->scale,
        ] + $page);
        $pdf->SetDirectionality('rtl');
        $pdf->SetTitle($title);
        $pdf->SetAuthor($this->brand->name);
        $pdf->SetCreator($this->brand->name);
        $pdf->shrink_tables_to_fit = 1;
        $pdf->packTableData = true;
        $pdf->WriteHTML($this->sized(view('report.pdf-css', ['brand' => $this->brand])->render()), HTMLParserMode::HEADER_CSS);

        return $pdf;
    }

    /** The full letterhead on page one, a slim line with the title on the pages after it, and page numbers on all. */
    private function letterhead(Mpdf $pdf, string $view, array $data): void
    {
        $k = $this->scale;
        $data += ['brand' => $this->brand, 'width' => $pdf->w, 'k' => $k];
        $pdf->DefHTMLHeaderByName('slim', $this->sized(view($view, $data + ['first' => false])->render()));
        $pdf->DefHTMLFooterByName('foot', $this->sized(view('report.pdf-footer', ['brand' => $this->brand])->render()));
        $pdf->AddPageByArray([
            'margin-top' => 44 * $k, 'margin-header' => 0,
        ]);
        $pdf->WriteFixedPosHTML($this->sized(view($view, $data + ['first' => true])->render()), 0, 0, $pdf->w, 42 * $k);
        $pdf->SetHTMLHeaderByName('slim');
        $pdf->SetHTMLFooterByName('foot');
        $pdf->tMargin = 22;
        $pdf->orig_tMargin = 22;
    }

    /** @return list<Column> */
    private function columns(Section $section, bool $all): array
    {
        return array_values(array_filter($section->columns, fn (Column $c) => $all || $c->pdf));
    }

    /** The views are written for A4; a smaller page has smaller letters. Only what a style says, never the shop's own words. */
    private function sized(string $html): string
    {
        return $this->scale === 1.0 ? $html : (string) preg_replace_callback('/(font-size:\s*)(\d+(?:\.\d+)?)pt/', fn ($m) => $m[1].round((float) $m[2] * $this->scale, 2).'pt', $html);
    }

    private function section(Mpdf $pdf, Section $section, bool $all): void
    {
        $columns = $this->columns($section, $all);
        $max = $all ? self::MAX_ROWS_A3 : self::MAX_ROWS;
        $totals = [];
        foreach ($columns as $column) {
            if ($column->total) {
                $totals[$column->key] = 0;
            }
        }

        $known = $section->count !== null && array_diff_key($totals, $section->totals ?? []) === [];
        $count = 0;
        $rows = [];
        foreach ($section->rows as $row) {
            if ($known && $count === $max) {
                break;
            }
            $count++;
            foreach ($totals as $key => $_) {
                $totals[$key] += (float) ($row[$key] ?? 0);
            }
            if ($count <= $max) {
                $rows[] = $row;
            }
        }

        if ($known) {
            $count = $section->count;
            $totals = array_intersect_key($section->totals ?? [], $totals);
        }

        // a title alone at the foot of a page reads as an empty table: it goes with its first rows
        if ($pdf->h - $pdf->bMargin - $pdf->y < ($count === 0 ? 25 : 42)) {
            $pdf->AddPage();
        }

        $this->html($pdf, view('report.pdf-table', [
            'section' => $section, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals,
            'count' => $count, 'cut' => $count > $max, 'max' => $max, 'brand' => $this->brand,
            'span' => array_sum(array_map(fn (Column $c) => $c->width, $columns)),
        ])->render());
    }

    /** mPDF runs its own regular expressions over the whole string; a long table needs a higher limit than PHP's default. */
    private function html(Mpdf $pdf, string $html): void
    {
        $html = $this->sized($html);
        // Invisible direction marks come along with names copied from other sites, and one at the end of a cell stops mPDF.
        $html = preg_replace('/[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $html) ?? $html;
        $old = ini_set('pcre.backtrack_limit', (string) max(1_000_000, strlen($html) * 2));
        try {
            $pdf->WriteHTML($html, HTMLParserMode::HTML_BODY);
        } finally {
            if ($old !== false) {
                ini_set('pcre.backtrack_limit', $old);
            }
        }
    }

    private function save(Mpdf $pdf): string
    {
        $path = Download::temp('pdf');
        $pdf->Output($path, Destination::FILE);

        return $path;
    }
}
