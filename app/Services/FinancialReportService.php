<?php

namespace App\Services;

use App\Exports\FinancialReportExport;
use App\Models\SavingsDeposit;
use App\Models\SavingsGoal;
use App\Repositories\Contracts\FinancialReportRepositoryInterface;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class FinancialReportService
{
    public function __construct(
        protected FinancialReportRepositoryInterface $financialReportRepository
    ) {}

    /**
     * Membuat rekapitulasi laporan keuangan user.
     *
     * @return array<string, mixed>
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

        $savingsDeposits = $this->financialReportRepository->getSavingsDepositsByPeriod(
            $userId,
            $startDate,
            $endDate
        );

        $savingsGoals = $this->financialReportRepository->getSavingsGoalsByUser($userId);
        $currentBalance = $this->financialReportRepository->getTotalWalletBalance($userId);

        $totalSavingsDeposit = (float) $savingsDeposits->sum(
            fn (SavingsDeposit $deposit): float => (float) $deposit->amount
        );
        $totalCurrentSavings = (float) $savingsGoals->sum(
            fn (SavingsGoal $goal): float => (float) $goal->current_amount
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
                'total_savings_deposit' => $totalSavingsDeposit,
                'total_current_savings' => $totalCurrentSavings,
                'current_balance' => $currentBalance,
            ],
            'transactions' => $transactions,
            'expense_by_category' => $expenseSummary,
            'savings_goals' => $savingsGoals,
            'savings_deposits' => $savingsDeposits,
        ];
    }

    /**
     * Membuat file Excel laporan keuangan.
     *
     * @param  array<string, mixed>  $report
     */
    public function exportReportToExcel(array $report): Spreadsheet
    {
        $export = new FinancialReportExport;

        return $export->generate($report);
    }
}
