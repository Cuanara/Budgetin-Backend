<?php

namespace App\Services;

use App\Exports\FinancialReportExport;
use App\Models\SavingsDeposit;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Repositories\Contracts\FinancialReportRepositoryInterface;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class FinancialReportService
{
    public function __construct(
        protected FinancialReportRepositoryInterface $financialReportRepository
    ) {}

    /**
     * Membuat rekapitulasi laporan keuangan user dengan single-pass aggregation
     * agar meminimalkan query berulang ke database.
     *
     * @return array<string, mixed>
     */
    public function generateReport(
        string $userId,
        string $startDate,
        string $endDate
    ): array {
        $walletSummary = $this->financialReportRepository->getUserWalletSummary($userId);
        $walletIds = $walletSummary['wallet_ids'];
        $currentBalance = $walletSummary['total_balance'];
        $wishlistWalletBalance = $walletSummary['wishlist_balance'];

        $transactions = $this->financialReportRepository->getTransactionsForWalletsByPeriod(
            $walletIds,
            $startDate,
            $endDate
        );

        // Hitung total pemasukan, pengeluaran, dan ringkasan per kategori dalam 1 kali iterasi
        $totalIncome = 0.0;
        $totalExpense = 0.0;
        /** @var array<string, array{category_id: string, category_name: string, total_amount: float}> $expenseByCategoryMap */
        $expenseByCategoryMap = [];

        foreach ($transactions as $transaction) {
            /** @var Transaction $transaction */
            $amount = (float) $transaction->amount;

            if ($transaction->type === 'income') {
                $totalIncome += $amount;
            } elseif ($transaction->type === 'expense') {
                $totalExpense += $amount;

                if ($transaction->category !== null) {
                    $categoryId = (string) $transaction->category->id;

                    if (! isset($expenseByCategoryMap[$categoryId])) {
                        $expenseByCategoryMap[$categoryId] = [
                            'category_id' => $categoryId,
                            'category_name' => (string) $transaction->category->name,
                            'total_amount' => 0.0,
                        ];
                    }

                    $expenseByCategoryMap[$categoryId]['total_amount'] += $amount;
                }
            }
        }

        $expenseSummary = array_values($expenseByCategoryMap);
        usort(
            $expenseSummary,
            static fn (array $a, array $b): int => $b['total_amount'] <=> $a['total_amount']
        );

        $savingsDeposits = $this->financialReportRepository->getSavingsDepositsForWalletsByPeriod(
            $userId,
            $walletIds,
            $startDate,
            $endDate
        );

        $savingsGoals = $this->financialReportRepository->getSavingsGoalsForWallets($userId, $walletIds);

        $totalSavingsDeposit = 0.0;
        foreach ($savingsDeposits as $deposit) {
            /** @var SavingsDeposit $deposit */
            if (($deposit->type ?? 'deposit') === 'deposit') {
                $totalSavingsDeposit += (float) $deposit->amount;
            }
        }

        $totalCurrentSavings = 0.0;
        $hasWishlistGoal = false;

        foreach ($savingsGoals as $goal) {
            /** @var SavingsGoal $goal */
            if (strtolower(trim((string) $goal->name)) === 'wishlist') {
                $hasWishlistGoal = true;
                $syncedWishlistAmount = max((float) $goal->current_amount, $wishlistWalletBalance);
                $goal->setAttribute('current_amount', $syncedWishlistAmount);

                if ((float) $goal->target_amount <= 0) {
                    $goal->setAttribute(
                        'target_amount',
                        $this->financialReportRepository->getActiveWishlistTargetTotal($userId)
                    );
                }

                $totalCurrentSavings += $syncedWishlistAmount;

                continue;
            }

            $totalCurrentSavings += (float) $goal->current_amount;
        }

        if (! $hasWishlistGoal && $wishlistWalletBalance > 0) {
            $totalCurrentSavings += $wishlistWalletBalance;
        }

        return [
            'period' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'summary' => [
                'total_income' => $totalIncome,
                'total_expense' => $totalExpense,
                'balance_difference' => $totalIncome - $totalExpense,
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
