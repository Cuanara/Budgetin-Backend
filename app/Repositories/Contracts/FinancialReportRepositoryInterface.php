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
     * Mengambil daftar ID wallet, total saldo utama, dan saldo wallet Wishlist milik user dalam satu query.
     *
     * @return array{wallet_ids: array<int, string>, total_balance: float, wishlist_balance: float}
     */
    public function getUserWalletSummary(string $userId): array;

    /**
     * @param  array<int, string>  $walletIds
     * @return Collection<int, Transaction>
     */
    public function getTransactionsForWalletsByPeriod(
        array $walletIds,
        string $startDate,
        string $endDate
    ): Collection;

    /**
     * @param  array<int, string>  $walletIds
     * @return Collection<int, SavingsDeposit>
     */
    public function getSavingsDepositsForWalletsByPeriod(
        string $userId,
        array $walletIds,
        string $startDate,
        string $endDate
    ): Collection;

    /**
     * @param  array<int, string>  $walletIds
     * @return Collection<int, SavingsGoal>
     */
    public function getSavingsGoalsForWallets(string $userId, array $walletIds): Collection;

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

    public function getActiveWishlistTargetTotal(string $userId): float;
}
