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
    /**
     * @param  array<string, mixed>  $report
     */
    public function generate(array $report): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Laporan Keuangan');

        // Judul, periode, dan ringkasan keuangan (termasuk tabungan)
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
            /** @var Transaction $category */
            $categoryRows[] = [
                $number++,
                (string) $category->getAttribute('category_name'),
                (float) $category->getAttribute('total_amount'),
            ];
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
            $transactionRows[] = [
                $number++,
                $transaction->transaction_date->format('d-m-Y'),
                $transaction->type === 'income' ? 'Pemasukan' : 'Pengeluaran',
                $transaction->category->name ?? 'Tanpa Kategori',
                (float) $transaction->amount,
                $transaction->description ?? '-',
            ];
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

            $savingsDepositRows[] = [
                $number++,
                Carbon::parse($deposit->deposit_date)->format('d-m-Y'),
                $goalName,
                $goalStatus,
                (float) $deposit->amount,
                $deposit->notes ?? '-',
            ];
        }

        if ($savingsDepositRows !== []) {
            $sheet->fromArray($savingsDepositRows, null, "A{$savingsDepositDataRow}", true);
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
        $this->styleHeader($sheet, "A{$transactionTitleRow}:F{$transactionTitleRow}");
        $this->styleHeader($sheet, "A{$transactionHeaderRow}:F{$transactionHeaderRow}");
        $this->styleHeader($sheet, "A{$savingsGoalTitleRow}:F{$savingsGoalTitleRow}");
        $this->styleHeader($sheet, "A{$savingsGoalHeaderRow}:F{$savingsGoalHeaderRow}");
        $this->styleHeader($sheet, "A{$savingsDepositTitleRow}:F{$savingsDepositTitleRow}");
        $this->styleHeader($sheet, "A{$savingsDepositHeaderRow}:F{$savingsDepositHeaderRow}");

        // Format mata uang
        $sheet->getStyle('B5:B10')
            ->getNumberFormat()
            ->setFormatCode('"Rp" #,##0.00');

        if ($categoryRows !== []) {
            $sheet->getStyle('F6:F'.(5 + count($categoryRows)))
                ->getNumberFormat()
                ->setFormatCode('"Rp" #,##0.00');
        }

        if ($transactionRows !== []) {
            $sheet->getStyle("E{$transactionDataRow}:E".($transactionDataRow + count($transactionRows) - 1))
                ->getNumberFormat()
                ->setFormatCode('"Rp" #,##0.00');
        }

        if ($savingsGoalRows !== []) {
            $goalLastRow = $savingsGoalDataRow + count($savingsGoalRows) - 1;
            $sheet->getStyle("C{$savingsGoalDataRow}:D{$goalLastRow}")
                ->getNumberFormat()
                ->setFormatCode('"Rp" #,##0.00');
        }

        if ($savingsDepositRows !== []) {
            $depositLastRow = $savingsDepositDataRow + count($savingsDepositRows) - 1;
            $sheet->getStyle("E{$savingsDepositDataRow}:E{$depositLastRow}")
                ->getNumberFormat()
                ->setFormatCode('"Rp" #,##0.00');
        }

        // Lebar kolom otomatis
        foreach (range('A', 'F') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        return $spreadsheet;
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
