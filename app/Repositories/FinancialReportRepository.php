<?php

namespace App\Repositories;

use App\Models\SavingsDeposit;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Models\Wishlist;
use App\Repositories\Contracts\FinancialReportRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * @extends BaseRepository<Transaction>
 */
class FinancialReportRepository extends BaseRepository implements FinancialReportRepositoryInterface
{
    protected function model(): string
    {
        return Transaction::class;
    }

    /**
     * Mengambil daftar ID wallet, total saldo utama, dan saldo wallet Wishlist milik user dalam satu query.
     *
     * @return array{wallet_ids: array<int, string>, total_balance: float, wishlist_balance: float}
     */
    public function getUserWalletSummary(string $userId): array
    {
        $wallets = Wallet::query()
            ->where('user_id', $userId)
            ->get(['id', 'name', 'balance']);

        $walletIds = [];
        $totalBalance = 0.0;
        $wishlistBalance = 0.0;

        foreach ($wallets as $wallet) {
            $walletIds[] = (string) $wallet->id;

            if ($wallet->name === WishlistRepository::WISHLIST_WALLET_NAME) {
                $wishlistBalance += (float) $wallet->balance;
            } else {
                $totalBalance += (float) $wallet->balance;
            }
        }

        return [
            'wallet_ids' => $walletIds,
            'total_balance' => $totalBalance,
            'wishlist_balance' => $wishlistBalance,
        ];
    }

    /**
     * Mengambil transaksi user berdasarkan daftar wallet_id dan periode (ramah index).
     *
     * @param  array<int, string>  $walletIds
     * @return Collection<int, Transaction>
     */
    public function getTransactionsForWalletsByPeriod(
        array $walletIds,
        string $startDate,
        string $endDate
    ): Collection {
        if ($walletIds === []) {
            return new Collection;
        }

        return $this->model
            ->newQuery()
            ->select([
                'id',
                'wallet_id',
                'category_id',
                'type',
                'amount',
                'transaction_date',
                'notes',
            ])
            ->with('category:id,name')
            ->whereIn('wallet_id', $walletIds)
            ->whereBetween('transaction_date', [$startDate, $endDate])
            ->orderByDesc('transaction_date')
            ->get();
    }

    /**
     * Mengambil riwayat setoran tabungan user berdasarkan wallet_id dan periode (ramah index).
     *
     * @param  array<int, string>  $walletIds
     * @return Collection<int, SavingsDeposit>
     */
    public function getSavingsDepositsForWalletsByPeriod(
        string $userId,
        array $walletIds,
        string $startDate,
        string $endDate
    ): Collection {
        /** @var Collection<int, SavingsDeposit> $deposits */
        $deposits = SavingsDeposit::query()
            ->select([
                'id',
                'savings_goal_id',
                'wallet_id',
                'amount',
                'type',
                'deposit_date',
                'notes',
            ])
            ->with('savingsGoal:id,name,status')
            ->where('type', 'deposit')
            ->where(function (Builder $query) use ($userId, $walletIds): void {
                if ($walletIds !== []) {
                    $query->whereIn('wallet_id', $walletIds);
                }

                $query->orWhere(function (Builder $legacy) use ($userId): void {
                    $legacy->whereNull('wallet_id')
                        ->whereHas('savingsGoal.wishlists', fn (Builder $wlq) => $wlq->where('user_id', $userId));
                });
            })
            ->whereBetween('deposit_date', [$startDate, $endDate])
            ->orderByDesc('deposit_date')
            ->get();

        return $deposits;
    }

    /**
     * Mengambil daftar target tabungan milik user dengan kolom terbatas.
     *
     * @param  array<int, string>  $walletIds
     * @return Collection<int, SavingsGoal>
     */
    public function getSavingsGoalsForWallets(string $userId, array $walletIds): Collection
    {
        /** @var Collection<int, SavingsGoal> $goals */
        $goals = SavingsGoal::query()
            ->select([
                'id',
                'name',
                'target_amount',
                'current_amount',
                'status',
                'updated_at',
            ])
            ->where(function (Builder $query) use ($userId, $walletIds): void {
                $query->whereHas('wishlists', fn (Builder $wq) => $wq->where('user_id', $userId));

                if ($walletIds !== []) {
                    $query->orWhereHas('deposits', fn (Builder $dq) => $dq->whereIn('wallet_id', $walletIds));
                }
            })
            ->orderByDesc('updated_at')
            ->get();

        return $goals;
    }

    /**
     * Mengambil seluruh transaksi user berdasarkan periode.
     *
     * @return Collection<int, Transaction>
     */
    public function getTransactionsByPeriod(
        string $userId,
        string $startDate,
        string $endDate
    ): Collection {
        $walletSummary = $this->getUserWalletSummary($userId);

        return $this->getTransactionsForWalletsByPeriod(
            $walletSummary['wallet_ids'],
            $startDate,
            $endDate
        );
    }

    /**
     * @return array{total_income: float, total_expense: float}
     */
    public function getTotalsByPeriod(
        string $userId,
        string $startDate,
        string $endDate
    ): array {
        $walletSummary = $this->getUserWalletSummary($userId);

        if ($walletSummary['wallet_ids'] === []) {
            return [
                'total_income' => 0.0,
                'total_expense' => 0.0,
            ];
        }

        $totals = $this->model
            ->newQuery()
            ->whereIn('wallet_id', $walletSummary['wallet_ids'])
            ->whereBetween('transaction_date', [$startDate, $endDate])
            ->selectRaw("
                COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) as total_income,
                COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) as total_expense
            ")
            ->first();

        return [
            'total_income' => (float) ($totals->total_income ?? 0),
            'total_expense' => (float) ($totals->total_expense ?? 0),
        ];
    }

    /**
     * @return Collection<int, Transaction>
     */
    public function getExpenseSummaryByCategory(
        string $userId,
        string $startDate,
        string $endDate
    ): Collection {
        $walletSummary = $this->getUserWalletSummary($userId);

        if ($walletSummary['wallet_ids'] === []) {
            return new Collection;
        }

        return $this->model
            ->newQuery()
            ->join('categories', 'transactions.category_id', '=', 'categories.id')
            ->whereIn('transactions.wallet_id', $walletSummary['wallet_ids'])
            ->where('transactions.type', 'expense')
            ->whereBetween('transactions.transaction_date', [$startDate, $endDate])
            ->whereNull('categories.deleted_at')
            ->select(
                'categories.id as category_id',
                'categories.name as category_name',
                DB::raw('SUM(transactions.amount) as total_amount')
            )
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('total_amount')
            ->get();
    }

    /**
     * Mengambil riwayat setoran tabungan user berdasarkan periode.
     *
     * @return Collection<int, SavingsDeposit>
     */
    public function getSavingsDepositsByPeriod(
        string $userId,
        string $startDate,
        string $endDate
    ): Collection {
        $walletSummary = $this->getUserWalletSummary($userId);

        return $this->getSavingsDepositsForWalletsByPeriod(
            $userId,
            $walletSummary['wallet_ids'],
            $startDate,
            $endDate
        );
    }

    /**
     * Mengambil daftar target tabungan milik user.
     *
     * @return Collection<int, SavingsGoal>
     */
    public function getSavingsGoalsByUser(string $userId): Collection
    {
        /** @var Collection<int, SavingsGoal> $goals */
        $goals = SavingsGoal::query()
            ->where('user_id', $userId)
            ->orderByDesc('updated_at')
            ->get();

        return $this->getSavingsGoalsForWallets($userId, $walletSummary['wallet_ids']);
    }

    /**
     * Menghitung total sisa saldo dompet milik user saat ini.
     */
    public function getTotalWalletBalance(string $userId): float
    {
        return $this->getUserWalletSummary($userId)['total_balance'];
    }

    /**
     * Menghitung total target harga seluruh wishlist aktif milik user.
     */
    public function getActiveWishlistTargetTotal(string $userId): float
    {
        return (float) Wishlist::query()
            ->where('user_id', $userId)
            ->whereIn('status', ['delayed', 'pending_decision'])
            ->sum('price');
    }
}
