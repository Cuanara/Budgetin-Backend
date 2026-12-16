<?php

namespace App\Exports;

use App\Models\SavingsDeposit;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class FinancialReportExport
{
    private const CURRENCY_FORMAT = '"Rp" #,##0.00';

    /** @var array<string, mixed> */
    private const TITLE_STYLE = [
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
    ];

    /** @var array<string, mixed> */
    private const HEADER_STYLE = [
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
    ];

    /**
     * @param  array<string, mixed>  $report
     */
    public function generate(array $report): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Laporan Keuangan');

        // Lebar kolom minimum default agar tidak perlu setAutoSize() yang lambat di PhpSpreadsheet
        $columnWidths = [
            'A' => 34.0,
            'B' => 22.0,
            'C' => 20.0,
            'D' => 20.0,
            'E' => 20.0,
            'F' => 26.0,
        ];

        // Judul, periode, dan ringkasan keuangan (termasuk tabungan & sisa saldo)
        $sheet->fromArray([
            ['LAPORAN KEUANGAN BUDGETIN'],
            [
                'Periode',
                $report['period']['start_date'].' - '.$report['period']['end_date'],
            ],
            [],
            ['Ringkasan Keuangan', 'Jumlah'],
            ['Total Pemasukan', (float) ($report['summary']['total_income'] ?? 0)],
            ['Total Pengeluaran', (float) ($report['summary']['total_expense'] ?? 0)],
            ['Selisih', (float) ($report['summary']['balance_difference'] ?? 0)],
            ['Total Setoran Tabungan (Periode)', (float) ($report['summary']['total_savings_deposit'] ?? 0)],
            ['Total Saldo Tabungan Saat Ini', (float) ($report['summary']['total_current_savings'] ?? 0)],
            ['Sisa Saldo Saat Ini', (float) ($report['summary']['current_balance'] ?? 0)],
        ], null, 'A1', true);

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
            if (is_array($category)) {
                $categoryName = (string) ($category['category_name'] ?? 'Tanpa Kategori');
                $categoryAmount = (float) ($category['total_amount'] ?? 0);
            } else {
                /** @var Transaction $category */
                $categoryName = (string) $category->getAttribute('category_name');
                $categoryAmount = (float) $category->getAttribute('total_amount');
            }

            $categoryRows[] = [
                $number++,
                $categoryName,
                $categoryAmount,
            ];

            $columnWidths['E'] = max($columnWidths['E'], $this->estimateWidth($categoryName, 40.0));
        }

        if ($categoryRows !== []) {
            $sheet->fromArray($categoryRows, null, 'D6', true);
        }

        // Rincian transaksi diletakkan di bawah kedua tabel atas
        $transactionTitleRow = max(12, 5 + count($categoryRows) + 2);
        $transactionHeaderRow = $transactionTitleRow + 1;
        $transactionDataRow = $transactionHeaderRow + 1;

        $sheet->setCellValue("A{$transactionTitleRow}", 'Rincian Transaksi');
        $sheet->mergeCells("A{$transactionTitleRow}:F{$transactionTitleRow}");

        $sheet->fromArray([
            ['No', 'Tanggal', 'Jenis', 'Kategori', 'Jumlah', 'Catatan'],
        ], null, "A{$transactionHeaderRow}");

        $transactionRows = [];
        $number = 1;

        foreach ($report['transactions'] as $transaction) {
            /** @var Transaction $transaction */
            $categoryName = $transaction->category->name ?? 'Tanpa Kategori';
            $notes = $transaction->description ?? '-';

            $transactionRows[] = [
                $number++,
                $transaction->transaction_date->format('d-m-Y'),
                $transaction->type === 'income' ? 'Pemasukan' : 'Pengeluaran',
                $categoryName,
                (float) $transaction->amount,
                $notes,
            ];

            $columnWidths['D'] = max($columnWidths['D'], $this->estimateWidth($categoryName, 36.0));
            $columnWidths['F'] = max($columnWidths['F'], $this->estimateWidth($notes, 48.0));
        }

        if ($transactionRows !== []) {
            $sheet->fromArray($transactionRows, null, "A{$transactionDataRow}", true);
        }

        $transactionEndRow = $transactionRows !== []
            ? $transactionDataRow + count($transactionRows) - 1
            : $transactionHeaderRow;

        // Ringkasan Target Tabungan
        $savingsGoalTitleRow = $transactionEndRow + 2;
        $savingsGoalHeaderRow = $savingsGoalTitleRow + 1;
        $savingsGoalDataRow = $savingsGoalHeaderRow + 1;

        $sheet->setCellValue("A{$savingsGoalTitleRow}", 'Ringkasan Target Tabungan');
        $sheet->mergeCells("A{$savingsGoalTitleRow}:F{$savingsGoalTitleRow}");

        $sheet->fromArray([
            ['No', 'Target Tabungan', 'Target Dana', 'Terkumpul', 'Progress', 'Status'],
        ], null, "A{$savingsGoalHeaderRow}");

        $savingsGoalRows = [];
        $number = 1;

        foreach ($report['savings_goals'] ?? [] as $goal) {
            /** @var SavingsGoal $goal */
            $targetAmount = (float) $goal->target_amount;
            $currentAmount = (float) $goal->current_amount;
            $progress = $targetAmount > 0
                ? min(100.0, ($currentAmount / $targetAmount) * 100)
                : 0.0;

            $savingsGoalRows[] = [
                $number++,
                $goal->name,
                $targetAmount,
                $currentAmount,
                number_format($progress, 1).'%',
                $this->formatGoalStatus((string) $goal->status),
            ];

            $columnWidths['B'] = max($columnWidths['B'], $this->estimateWidth($goal->name, 36.0));
        }

        if ($savingsGoalRows !== []) {
            $sheet->fromArray($savingsGoalRows, null, "A{$savingsGoalDataRow}", true);
        }

        $savingsGoalEndRow = $savingsGoalRows !== []
            ? $savingsGoalDataRow + count($savingsGoalRows) - 1
            : $savingsGoalHeaderRow;

        // Rincian Setoran Tabungan pada Periode
        $savingsDepositTitleRow = $savingsGoalEndRow + 2;
        $savingsDepositHeaderRow = $savingsDepositTitleRow + 1;
        $savingsDepositDataRow = $savingsDepositHeaderRow + 1;

        $sheet->setCellValue("A{$savingsDepositTitleRow}", 'Rincian Setoran Tabungan');
        $sheet->mergeCells("A{$savingsDepositTitleRow}:F{$savingsDepositTitleRow}");

        $sheet->fromArray([
            ['No', 'Tanggal', 'Target Tabungan', 'Status Target', 'Jumlah Setoran', 'Catatan'],
        ], null, "A{$savingsDepositHeaderRow}");

        $savingsDepositRows = [];
        $number = 1;

        foreach ($report['savings_deposits'] ?? [] as $deposit) {
            /** @var SavingsDeposit $deposit */
            $goalName = $deposit->savingsGoal->name ?? 'Tabungan';
            $goalStatus = isset($deposit->savingsGoal->status)
                ? $this->formatGoalStatus((string) $deposit->savingsGoal->status)
                : '-';
            $depositNotes = $deposit->notes ?? '-';

            $savingsDepositRows[] = [
                $number++,
                Carbon::parse($deposit->deposit_date)->format('d-m-Y'),
                $goalName,
                $goalStatus,
                (float) $deposit->amount,
                $depositNotes,
            ];

            $columnWidths['C'] = max($columnWidths['C'], $this->estimateWidth($goalName, 36.0));
            $columnWidths['F'] = max($columnWidths['F'], $this->estimateWidth($depositNotes, 48.0));
        }

        if ($savingsDepositRows !== []) {
            $sheet->fromArray($savingsDepositRows, null, "A{$savingsDepositDataRow}", true);
        }

        // Styling judul utama & header tabel
        $sheet->getStyle('A1:F1')->applyFromArray(self::TITLE_STYLE);

        $headerRanges = [
            'A4:B4',
            'D4:F4',
            'D5:F5',
            "A{$transactionTitleRow}:F{$transactionTitleRow}",
            "A{$transactionHeaderRow}:F{$transactionHeaderRow}",
            "A{$savingsGoalTitleRow}:F{$savingsGoalTitleRow}",
            "A{$savingsGoalHeaderRow}:F{$savingsGoalHeaderRow}",
            "A{$savingsDepositTitleRow}:F{$savingsDepositTitleRow}",
            "A{$savingsDepositHeaderRow}:F{$savingsDepositHeaderRow}",
        ];

        foreach ($headerRanges as $range) {
            $this->styleHeader($sheet, $range);
        }

        // Format mata uang
        $sheet->getStyle('B5:B10')
            ->getNumberFormat()
            ->setFormatCode(self::CURRENCY_FORMAT);

        if ($categoryRows !== []) {
            $sheet->getStyle('F6:F'.(5 + count($categoryRows)))
                ->getNumberFormat()
                ->setFormatCode(self::CURRENCY_FORMAT);
        }

        if ($transactionRows !== []) {
            $sheet->getStyle("E{$transactionDataRow}:E".($transactionDataRow + count($transactionRows) - 1))
                ->getNumberFormat()
                ->setFormatCode(self::CURRENCY_FORMAT);
        }

        if ($savingsGoalRows !== []) {
            $goalLastRow = $savingsGoalDataRow + count($savingsGoalRows) - 1;
            $sheet->getStyle("C{$savingsGoalDataRow}:D{$goalLastRow}")
                ->getNumberFormat()
                ->setFormatCode(self::CURRENCY_FORMAT);
        }

        if ($savingsDepositRows !== []) {
            $depositLastRow = $savingsDepositDataRow + count($savingsDepositRows) - 1;
            $sheet->getStyle("E{$savingsDepositDataRow}:E{$depositLastRow}")
                ->getNumberFormat()
                ->setFormatCode(self::CURRENCY_FORMAT);
        }

        // Terapkan lebar kolom yang dihitung cepat dalam satu iterasi
        foreach ($columnWidths as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }

        return $spreadsheet;
    }

    private function estimateWidth(string $text, float $maxWidth): float
    {
        return min($maxWidth, (float) (mb_strlen($text) + 4));
    }

    private function formatGoalStatus(string $status): string
    {
        return match ($status) {
            'active' => 'Aktif',
            'completed' => 'Tercapai',
            'cancelled' => 'Dibatalkan',
            default => ucfirst($status),
        };
    }

    private function styleHeader(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray(self::HEADER_STYLE);
    }
}
