<?php

namespace App\Services;

use App\Repositories\Contracts\FinancialReportRepositoryInterface;
use App\Exports\FinancialReportExport;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class FinancialReportService
{
    public function __construct(
        protected FinancialReportRepositoryInterface $financialReportRepository
    ) {}

    /**
     * Membuat rekapitulasi laporan keuangan user.
     */
    public function generateReport(
        string $userId,
        string $startDate,
        string $endDate
    ): array {
        $totals = $this->financialReportRepository->getTotalsByPeriod(
            $userId,
            $startDate,
            $endDate
        );

        $transactions = $this->financialReportRepository->getTransactionsByPeriod(
            $userId,
            $startDate,
            $endDate
        );

        $expenseSummary = $this->financialReportRepository->getExpenseSummaryByCategory(
            $userId,
            $startDate,
            $endDate
        );

        return [
            'period' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'summary' => [
                'total_income' => $totals['total_income'],
                'total_expense' => $totals['total_expense'],
                'balance_difference' => $totals['total_income'] - $totals['total_expense'],
            ],
            'transactions' => $transactions,
            'expense_by_category' => $expenseSummary,
        ];
    }

         //Membuat file Excel laporan keuangan.

        public function exportReportToExcel(array $report): Spreadsheet
        {
            $export = new FinancialReportExport();

            return $export->generate($report);
        }
}
