<?php

namespace Tests\Unit;

use App\Domains\Members\Services\MemberExportService;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class MemberExportServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function data(string $format): array
    {
        // Diagnostic Unicode names exercise transliteration, PDF glyphs and safe literal cell text.
        return ['apartmentName' => 'İı / Apartments', 'format' => $format, 'rows' => [
            ['unitNumber' => '=1+1', 'fullName' => '=HYPERLINK("https://example.org")', 'phoneNumber' => '5321234567', 'residentType' => 'Tenant',
                'accrualTotal' => 1234.56, 'paymentTotal' => 34.56, 'balance' => 1200.0, 'balanceStatus' => 'InDebt'],
            ['unitNumber' => '02', 'fullName' => 'Çığ Öztürk <b>Şule</b>', 'phoneNumber' => '5321234568', 'residentType' => 'Owner',
                'accrualTotal' => 0.0, 'paymentTotal' => 20.5, 'balance' => -20.5, 'balanceStatus' => 'InCredit'],
        ]];
    }

    public function test_xlsx_has_seven_columns_literal_text_numeric_money_and_frozen_colored_rows(): void
    {
        CarbonImmutable::setTestNow('2026-10-23 14:05:00 UTC');
        $file = (new MemberExportService)->generate($this->data('xlsx'));
        self::assertSame('member-list-ii-apartments-20261023-1405.xlsx', $file['fileName']);
        self::assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $file['contentType']);
        $path = tempnam(sys_get_temp_dir(), 'members-xlsx-');
        try {
            file_put_contents($path, $file['bytes']);
            $book = IOFactory::load($path);
            $sheet = $book->getActiveSheet();
            self::assertSame('G', $sheet->getHighestColumn());
            self::assertSame(3, $sheet->getHighestRow());
            self::assertSame('A2', $sheet->getFreezePane());
            self::assertSame(DataType::TYPE_STRING, $sheet->getCell('A2')->getDataType());
            self::assertSame(DataType::TYPE_STRING, $sheet->getCell('B2')->getDataType());
            self::assertSame('=1+1', $sheet->getCell('A2')->getValue());
            self::assertSame('5321234567', $sheet->getCell('C2')->getValue());
            self::assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('E2')->getDataType());
            self::assertSame(1234.56, $sheet->getCell('E2')->getValue());
            self::assertSame('#,##0.00', $sheet->getStyle('E2')->getNumberFormat()->getFormatCode());
            self::assertSame('FFEBEB', $sheet->getStyle('A2')->getFill()->getStartColor()->getRGB());
            self::assertSame('E8F5E9', $sheet->getStyle('G3')->getFill()->getStartColor()->getRGB());
            self::assertSame('Tenant', $sheet->getCell('D2')->getValue());
            self::assertSame('İı  Apartments', $sheet->getTitle());
            $book->disconnectWorksheets();
        } finally {
            unlink($path);
        }
    }

    public function test_pdf_renders_turkish_text_literal_html_amounts_and_landscape_pages(): void
    {
        $binary = (new ExecutableFinder)->find('pdftotext');
        if ($binary === null) {
            self::markTestSkipped('Install poppler-utils to verify extracted Turkish PDF text.');
        }
        $file = (new MemberExportService)->generate($this->data('pdf'));
        self::assertSame('application/pdf', $file['contentType']);
        self::assertStringStartsWith('%PDF-', $file['bytes']);
        self::assertMatchesRegularExpression('/\/MediaBox\s*\[\s*0(?:\.0+)?\s+0(?:\.0+)?\s+841\.\d+\s+595\.\d+\s*\]/', $file['bytes']);
        $path = tempnam(sys_get_temp_dir(), 'members-pdf-');
        try {
            file_put_contents($path, $file['bytes']);
            $process = new Process([$binary, '-layout', $path, '-']);
            $process->mustRun();
            $text = $process->getOutput();
            foreach (['İı / Apartments - Member List', 'Çığ Öztürk <b>Şule</b>', 'Tenant', '1,234.56', '-20.50', 'Record count: 2', 'Page 1 / 1'] as $expected) {
                self::assertStringContainsString($expected, $text);
            }
        } finally {
            unlink($path);
        }
    }

    public function test_sheet_name_is_sanitized_and_truncated_to_31_characters(): void
    {
        $data = $this->data('xlsx');
        $data['apartmentName'] = str_repeat('İ', 40).'[]:*?/\\';
        $data['rows'] = [];
        $path = tempnam(sys_get_temp_dir(), 'members-empty-');
        try {
            file_put_contents($path, (new MemberExportService)->generate($data)['bytes']);
            $book = IOFactory::load($path);
            self::assertSame(str_repeat('İ', 31), $book->getActiveSheet()->getTitle());
            self::assertSame(1, $book->getActiveSheet()->getHighestRow());
            $book->disconnectWorksheets();
        } finally {
            unlink($path);
        }
    }
}
