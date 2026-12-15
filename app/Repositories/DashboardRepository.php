<?php

namespace App\Repositories;

use App\Models\Budget;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Models\Wishlist;
use App\Repositories\Contracts\DashboardRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * @extends BaseRepository<Transaction>
 */
class DashboardRepository extends BaseRepository implements DashboardRepositoryInterface
{
    public function model(): string
    {
        return Transaction::class;
    }

    /**
     * @return Builder<Transaction>
     */
    private function userTransactionsQuery(string $userId): Builder
    {
        return Transaction::query()->whereIn(
            'wallet_id',
            Wallet::query()->select('id')->where('user_id', $userId)
        );
    }

    public function getMainWallet(string $userId): ?Wallet
    {
        return Wallet::where('user_id', $userId)
            ->where('name', 'Main Wallet')
            ->first()
            ?? Wallet::where('user_id', $userId)
                ->where('name', '!=', WishlistRepository::WISHLIST_WALLET_NAME)
                ->first();
    }

    /**
     * @return Collection<int, Transaction>
     */
    public function getMonthlyExpensesByCategory(string $userId, int $month, int $year): Collection
    {
        return $this->userTransactionsQuery($userId)
            ->with('category')
            ->where('type', 'expense')
            ->whereMonth('transaction_date', $month)
            ->whereYear('transaction_date', $year)
            ->selectRaw('category_id, SUM(amount) as total_amount')
            ->groupBy('category_id')
            ->get();
    }

    public function getMonthlyExpenseTotal(string $userId, int $month, int $year): float
    {
        return (float) $this->userTransactionsQuery($userId)
            ->where('type', 'expense')
            ->whereMonth('transaction_date', $month)
            ->whereYear('transaction_date', $year)
            ->sum('amount');
    }

    public function getMonthlyBudgetBasis(string $userId, int $month, int $year): float
    {
        $budget = Budget::where('user_id', $userId)
            ->where('month', $month)
            ->where('year', $year)
            ->first();

        if ($budget !== null && (float) $budget->total_income > 0) {
            return (float) $budget->total_income;
        }

        $wallet = $this->getMainWallet($userId);
        $walletBalance = $wallet !== null ? (float) $wallet->balance : 0.0;
        $monthlyExpense = $this->getMonthlyExpenseTotal($userId, $month, $year);

        return $walletBalance + $monthlyExpense;
    }

    /**
     * @return Collection<int, Transaction>
     */
    public function getRecentTransactions(string $userId, int $limit = 5): Collection
    {
        return $this->userTransactionsQuery($userId)
            ->with('category')
            ->orderByDesc('transaction_date')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    public function getTotalCurrentSavings(string $userId): float
    {
        return (float) SavingsGoal::query()
            ->where(function (Builder $query) use ($userId): void {
                $query->whereHas('wishlists', fn (Builder $wq) => $wq->where('user_id', $userId))
                    ->orWhereHas('deposits.wallet', fn (Builder $dq) => $dq->where('user_id', $userId));
            })
            ->where('status', '!=', 'cancelled')
            ->sum('current_amount');
    }

    public function getTotalActiveWishlistPrice(string $userId): float
    {
        return (float) Wishlist::where('user_id', $userId)
            ->whereIn('status', ['delayed', 'pending_decision'])
            ->sum('price');
    }

    /**
     * @return Collection<int, Transaction>
     */
    public function getAnnualExpensesByMonth(string $userId, int $year): Collection
    {
        return $this->userTransactionsQuery($userId)
            ->where('type', 'expense')
            ->whereYear('transaction_date', $year)
            ->selectRaw('MONTH(transaction_date) as month, SUM(amount) as total')
            ->groupByRaw('MONTH(transaction_date)')
            ->orderBy('month')
            ->get();
    }
}
