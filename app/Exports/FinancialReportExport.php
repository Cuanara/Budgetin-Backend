<?php

namespace App\Exports;

use DateTimeInterface;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class FinancialReportExport
{
    public function generate(array $report): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Laporan Keuangan');

        // Judul, periode, dan ringkasan keuangan
        $sheet->fromArray([
            ['LAPORAN KEUANGAN BUDGETIN'],
            [
                'Periode',
                $report['period']['start_date'].' - '.$report['period']['end_date'],
            ],
            [],
            ['Ringkasan Keuangan', 'Jumlah'],
            ['Total Pemasukan', $report['summary']['total_income']],
            ['Total Pengeluaran', $report['summary']['total_expense']],
            ['Selisih', $report['summary']['balance_difference']],
        ], null, 'A1');

        $sheet->mergeCells('A1:F1');
        $sheet->mergeCells('B2:F2');

        // Pengeluaran berdasarkan kategori di samping ringkasan
        $sheet->setCellValue('D4', 'Pengeluaran per Kategori');
        $sheet->mergeCells('D4:F4');

        $sheet->fromArray([
            ['No', 'Kategori', 'Total Pengeluaran'],
        ], null, 'D5');

        $categoryRows = [];
        $number = 1;

        foreach ($report['expense_by_category'] as $category) {
            $categoryRows[] = [
                $number++,
                $category->category_name,
                (float) $category->total_amount,
            ];
        }

        if ($categoryRows !== []) {
            $sheet->fromArray($categoryRows, null, 'D6');
        }

        // Rincian transaksi diletakkan di bawah kedua tabel
        $transactionTitleRow = max(9, 7 + count($categoryRows) + 2);
        $transactionHeaderRow = $transactionTitleRow + 1;
        $transactionDataRow = $transactionHeaderRow + 1;

        $sheet->setCellValue(
            "A{$transactionTitleRow}",
            'Rincian Transaksi'
        );

        $sheet->mergeCells(
            "A{$transactionTitleRow}:F{$transactionTitleRow}"
        );

        $sheet->fromArray([
            ['No', 'Tanggal', 'Jenis', 'Kategori', 'Jumlah', 'Catatan'],
        ], null, "A{$transactionHeaderRow}");

        $transactionRows = [];
        $number = 1;

        foreach ($report['transactions'] as $transaction) {
            $date = $transaction->transaction_date;

            $transactionRows[] = [
                $number++,
                $date instanceof DateTimeInterface
                    ? $date->format('d-m-Y')
                    : $date,
                $transaction->type === 'income'
                    ? 'Pemasukan'
                    : 'Pengeluaran',
                $transaction->category?->name ?? 'Tanpa Kategori',
                (float) $transaction->amount,
                $transaction->description ?? '-',
            ];
        }

        if ($transactionRows !== []) {
            $sheet->fromArray(
                $transactionRows,
                null,
                "A{$transactionDataRow}"
            );
        }

        // Styling judul utama
        $sheet->getStyle('A1:F1')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 16,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '2563EB'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
            ],
        ]);

        // Styling header tabel
        $this->styleHeader($sheet, 'A4:B4');
        $this->styleHeader($sheet, 'D4:F4');
        $this->styleHeader($sheet, 'D5:F5');
        $this->styleHeader(
            $sheet,
            "A{$transactionTitleRow}:F{$transactionTitleRow}"
        );
        $this->styleHeader(
            $sheet,
            "A{$transactionHeaderRow}:F{$transactionHeaderRow}"
        );

        // Format mata uang
        $sheet->getStyle('B5:B7')
            ->getNumberFormat()
            ->setFormatCode('"Rp" #,##0.00');

        if ($transactionRows !== []) {
            $sheet->getStyle(
                "E{$transactionDataRow}:E".(
                    $transactionDataRow + count($transactionRows) - 1
                )
            )->getNumberFormat()
                ->setFormatCode('"Rp" #,##0.00');
        }

        if ($categoryRows !== []) {
            $sheet->getStyle(
                'F6:F'.(5 + count($categoryRows))
            )->getNumberFormat()
                ->setFormatCode('"Rp" #,##0.00');
        }

        // Lebar kolom
        foreach (range('A', 'F') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        return $spreadsheet;
    }

    private function styleHeader($sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '2563EB'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
            ],
            'borders' => [
                'bottom' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => 'D1D5DB'],
                ],
            ],
        ]);
    }
}
