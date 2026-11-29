<?php

namespace App\Domains\Members\Services;

use App\Domains\Members\Enums\ResidentType;
use App\Domains\Transactions\Enums\BalanceStatus;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;
use Normalizer;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class MemberExportService
{
    private const HEADERS = ['Unit Number', 'Full Name', 'Mobile Phone', 'Resident Type', 'Accrual', 'Payment', 'Balance'];

    /** @return array{bytes: string, fileName: string, contentType: string} */
    public function generate(array $data): array
    {
        $now = CarbonImmutable::now('UTC');
        $prepared = Normalizer::normalize(mb_strtolower(str_replace(['ı', 'İ'], 'i', $data['apartmentName'])), Normalizer::FORM_D);
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', $prepared), '-') ?: 'apartment';
        $format = $data['format'];
        return [
            'bytes' => $format === 'pdf' ? $this->pdf($data['apartmentName'], $now, $data['rows']) : $this->xlsx($data['apartmentName'], $data['rows']),
            'fileName' => 'member-list-'.$slug.'-'.$now->format('Ymd-Hi').'.'.$format,
            'contentType' => $format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ];
    }

    private function xlsx(string $name, array $rows): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $title = trim(str_replace(['[', ']', ':', '*', '?', '/', '\\'], '', $name), " \t\n\r\0\x0B'");
        $sheet->setTitle(mb_substr($title ?: 'Member List', 0, 31));
        $sheet->fromArray(self::HEADERS, null, 'A1');
        $sheet->getStyle('A1:G1')->applyFromArray([
            'font' => ['bold' => true], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EEEEEE']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        foreach ($rows as $index => $row) {
            $line = $index + 2;
            foreach ([$row['unitNumber'], $row['fullName'], $row['phoneNumber'], $row['residentType'] === ResidentType::Tenant->value ? 'Tenant' : 'Owner'] as $column => $value) {
                $sheet->setCellValueExplicit([$column + 1, $line], $value, DataType::TYPE_STRING);
            }
            foreach (['accrualTotal', 'paymentTotal', 'balance'] as $column => $key) {
                $sheet->setCellValueExplicit([$column + 5, $line], $row[$key], DataType::TYPE_NUMERIC);
            }
            $color = $this->color($row);
            if ($color !== null) {
                $sheet->getStyle('A'.$line.':G'.$line)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color);
            }
        }
        if ($rows !== []) {
            $sheet->getStyle('E2:G'.(count($rows) + 1))->getNumberFormat()->setFormatCode('#,##0.00');
        }
        $sheet->freezePane('A2');
        foreach (range('A', 'G') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }
        $stream = fopen('php://temp', 'w+b');
        try {
            (new Xlsx($book))->save($stream);
            rewind($stream);
            return stream_get_contents($stream);
        } finally {
            fclose($stream);
            $book->disconnectWorksheets();
        }
    }

    private function pdf(string $name, CarbonImmutable $now, array $rows): string
    {
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<!doctype html><html lang="en"><head><meta charset="UTF-8"><style>
            @page { margin: 75px 20px 35px; } body { font-family: "DejaVu Sans"; font-size: 9px; }
            header { position: fixed; top: -58px; left: 0; right: 0; } h1 { font-size: 14px; margin: 0 0 5px; }
            .meta { font-size: 8px; color: #616161; } table { width: 100%; border-collapse: collapse; table-layout: fixed; }
            th, td { border-bottom: 1px solid #bdbdbd; padding: 4px 3px; overflow-wrap: break-word; }
            th { background: #eee; text-align: left; } thead { display: table-header-group; } tr { page-break-inside: avoid; }
            .amount { text-align: right; } .balance { font-weight: bold; }
            </style></head><body><header><h1>'.$escape($name).' - Member List</h1><div class="meta">Report date: '.$now->format('m/d/Y H:i').' - Record count: '.count($rows).'</div></header>
            <table><colgroup><col style="width:8%"><col style="width:25%"><col style="width:14%"><col style="width:12%"><col style="width:14%"><col style="width:14%"><col style="width:13%"></colgroup><thead><tr>';
        foreach (self::HEADERS as $index => $header) {
            $html .= '<th'.($index >= 4 ? ' class="amount"' : '').'>'.$escape($header).'</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $color = $this->color($row);
            $html .= '<tr'.($color === null ? '' : ' style="background:#'.$color.'"').'>';
            foreach ([$row['unitNumber'], $row['fullName'], $row['phoneNumber'], $row['residentType'] === ResidentType::Tenant->value ? 'Tenant' : 'Owner'] as $value) {
                $html .= '<td>'.$escape($value).'</td>';
            }
            foreach (['accrualTotal', 'paymentTotal', 'balance'] as $key) {
                $html .= '<td class="amount'.($key === 'balance' ? ' balance' : '').'">'.number_format($row[$key], 2, '.', ',').'</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table></body></html>';
        $options = new Options;
        $options->setDefaultFont('DejaVu Sans');
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $pdf = new Dompdf($options);
        $pdf->setPaper('A4', 'landscape');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();
        $pdf->getCanvas()->page_text(700, 568, 'Page {PAGE_NUM} / {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('DejaVu Sans'), 8, [0.38, 0.38, 0.38]);
        return $pdf->output();
    }

    private function color(array $row): ?string
    {
        return match ($row['balanceStatus']) { BalanceStatus::InDebt->value => 'FFEBEB', BalanceStatus::InCredit->value => 'E8F5E9', default => null };
    }
}
