<?php

namespace App\Repositories\Contracts;

use App\Models\Transaction;
use App\Models\Wallet;
use Illuminate\Support\Collection;

/**
 * @extends BaseRepositoryInterface<Transaction>
 */
interface DashboardRepositoryInterface extends BaseRepositoryInterface
{
    public function getMainWallet(string $userId): ?Wallet;

    /**
     * @return Collection<int, Transaction>
     */
    public function getAnnualExpensesByMonth(string $userId, int $year): Collection;

    /**
     * @return Collection<int, Transaction>
     */
    public function getMonthlyExpensesByCategory(string $userId, int $month, int $year): Collection;

    public function getMonthlyExpenseTotal(string $userId, int $month, int $year): float;

    public function getMonthlyBudgetBasis(string $userId, int $month, int $year): float;

    /**
     * @return Collection<int, Transaction>
     */
    public function getRecentTransactions(string $userId, int $limit = 5): Collection;

    public function getTotalCurrentSavings(string $userId): float;

    public function getTotalActiveWishlistPrice(string $userId): float;
}
