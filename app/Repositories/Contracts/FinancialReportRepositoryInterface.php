<?php

namespace App\Repositories\Contracts;

use App\Models\SavingsDeposit;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends BaseRepositoryInterface<Transaction>
 */
interface FinancialReportRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * @return Collection<int, Transaction>
     */
    public function getTransactionsByPeriod(
        string $userId,
        string $startDate,
        string $endDate
    ): Collection;

    /**
     * @return array{total_income: float, total_expense: float}
     */
    public function getTotalsByPeriod(
        string $userId,
        string $startDate,
        string $endDate
    ): array;

    /**
     * @return Collection<int, Transaction>
     */
    public function getExpenseSummaryByCategory(
        string $userId,
        string $startDate,
        string $endDate
    ): Collection;

    /**
     * @return Collection<int, SavingsDeposit>
     */
    public function getSavingsDepositsByPeriod(
        string $userId,
        string $startDate,
        string $endDate
    ): Collection;

    /**
     * @return Collection<int, SavingsGoal>
     */
    public function getSavingsGoalsByUser(string $userId): Collection;

    public function getTotalWalletBalance(string $userId): float;
}
