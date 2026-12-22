<?php

namespace Tests\Feature\Reports;

use App\Reports\Kit\Column;
use App\Reports\Kit\Download;
use App\Reports\Kit\PdfFile;
use App\Reports\Kit\Report;
use App\Reports\Kit\Section;
use App\Reports\Kit\XlsxFile;
use Tests\TestCase;
use ZipArchive;

/** The report kit, the same in the three shops: one report in, a PDF and a workbook out. */
class KitTest extends TestCase
{
    private function report(int $rows = 3): Report
    {
        $data = [];
        for ($i = 1; $i <= $rows; $i++) {
            $data[] = ['code' => 'A-'.$i, 'name' => $i === 1 ? '=HYPERLINK("http://x")' : "مريم\x0B & <علي>", 'phone' => '01012345678', 'total' => 100 * $i, 'at' => now()];
        }

        return new Report('orders', 'تقرير الطلبات', 'ديسمبر 2026', [
            ['label' => 'العدد', 'value' => $rows, 'type' => Column::INT], ['label' => 'الربح', 'value' => -50, 'type' => Column::MONEY],
        ], [new Section('طلبات [1/2]', [
            new Column('code', 'الكود', Column::CODE), new Column('name', 'الاسم'), new Column('phone', 'التليفون', Column::CODE),
            new Column('at', 'التاريخ', Column::DATE), new Column('total', 'الإجمالي', Column::MONEY, total: true),
        ], $data)], [['الحالة', 'الكل']], ['title' => 'باليوم', 'points' => [['label' => '1/12', 'value' => 5], ['label' => '2/12', 'value' => 9]]], ['ملاحظة']);
    }

    private function part(string $path, string $name): string
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        $xml = (string) $zip->getFromName($name);
        $zip->close();
        $this->assertNotFalse(simplexml_load_string($xml), $name.' is not valid XML');

        return $xml;
    }

    public function test_the_workbook_keeps_text_as_text_and_totals_follow_the_filter(): void
    {
        $path = (new XlsxFile($this->report()))->save();
        $sheet = $this->part($path, 'xl/worksheets/sheet2.xml');

        $this->assertStringContainsString('>01012345678</t>', $sheet);
        $this->assertStringContainsString('>=HYPERLINK(&quot;http://x&quot;)</t>', $sheet);
        $this->assertStringContainsString('<f>SUBTOTAL(109,E5:E7)</f>', $sheet);
        $this->assertStringContainsString('<autoFilter ref="A4:E7"/>', $sheet);
        $this->assertStringContainsString('rightToLeft="1"', $sheet);
        $this->assertStringNotContainsString("\x0B", $sheet);
        $this->assertStringContainsString('name="طلبات  1 2"', $this->part($path, 'xl/workbook.xml'));
        foreach (['xl/styles.xml', 'xl/worksheets/sheet1.xml', 'xl/drawings/drawing1.xml', '[Content_Types].xml'] as $name) {
            $this->part($path, $name);
        }
        unlink($path);
    }

    public function test_an_empty_report_still_makes_both_files(): void
    {
        $pdf = (new PdfFile)->report($this->report(0));
        $xlsx = (new XlsxFile($this->report(0)))->save();
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($pdf));
        $this->assertStringContainsString('SUBTOTAL(109,E5:E5)', $this->part($xlsx, 'xl/worksheets/sheet2.xml'));
        unlink($pdf);
        unlink($xlsx);
    }

    public function test_a_long_list_with_a_known_count_is_read_only_as_far_as_it_is_printed(): void
    {
        $read = 0;
        $rows = (function () use (&$read) {
            while (true) {
                yield ['n' => ++$read];
            }
        })();
        $pdf = (new PdfFile)->report(new Report('long', 'طويل', '2026', [], [
            new Section('صفوف', [new Column('n', 'رقم', Column::INT, total: true)], $rows, count: 90000, totals: ['n' => 5]),
        ]));

        $this->assertLessThanOrEqual(PdfFile::MAX_ROWS + 1, $read);
        unlink($pdf);
    }

    public function test_an_a3_page_with_every_column_stops_sooner(): void
    {
        $read = 0;
        $rows = (function () use (&$read) {
            while (true) {
                yield ['n' => ++$read];
            }
        })();
        $pdf = (new PdfFile)->report(new Report('long', 'طويل', '2026', [], [
            new Section('صفوف', [new Column('n', 'رقم', Column::INT)], $rows, count: 90000),
        ]), 'a3');

        $this->assertLessThanOrEqual(PdfFile::MAX_ROWS_A3 + 1, $read);
        unlink($pdf);
    }

    public function test_a_list_longer_than_the_page_can_take_is_cut_in_the_pdf(): void
    {
        $codes = new Column('codes', 'الطلبات', most: 2);
        $this->assertSame('#1، #2', $codes->shown('#1، #2'));
        $this->assertSame('#1، #2 '.str_replace(':n', '3', config('brand.labels.more')), $codes->shown('#1، #2، #3، #4، #5'));
        $this->assertStringContainsString(':n', config('brand.labels.more'));
        $this->assertNull($codes->shown(null));
        $this->assertSame('أ، ب، ج', (new Column('name', 'الاسم'))->shown('أ، ب، ج'));
    }

    public function test_a_name_copied_with_hidden_direction_marks_still_prints(): void
    {
        $rows = [['n' => "وجد وحيدًا \u{202C}"], ['n' => "\u{2067}مريم\u{2069}"], ['n' => "Sara \u{202C}"]];
        $pdf = (new PdfFile)->report(new Report('marks', 'أسماء', '2026', [], [new Section('أسماء', [new Column('n', 'الاسم')], $rows)]));

        $this->assertStringStartsWith('%PDF', (string) file_get_contents($pdf));
        unlink($pdf);
    }

    public function test_the_download_is_private_and_named_after_the_shop(): void
    {
        $response = Download::make($this->report(), 'pdf');
        $this->assertStringContainsString(config('brand.slug').'-orders-', $response->headers->get('content-disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('cache-control'));
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($response->getFile()->getPathname()));
        unlink($response->getFile()->getPathname());
    }
}
