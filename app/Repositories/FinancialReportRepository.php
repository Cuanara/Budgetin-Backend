<?php

namespace App\Repositories;

use App\Models\SavingsDeposit;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\Wallet;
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
     * Mengambil seluruh transaksi user berdasarkan periode.
     *
     * @return Collection<int, Transaction>
     */
    public function getTransactionsByPeriod(
        string $userId,
        string $startDate,
        string $endDate
    ): Collection {
        return $this->model
            ->newQuery()
            ->with('category')
            ->whereIn(
                'wallet_id',
                Wallet::query()
                    ->select('id')
                    ->where('user_id', $userId)
            )
            ->whereDate('transaction_date', '>=', $startDate)
            ->whereDate('transaction_date', '<=', $endDate)
            ->orderByDesc('transaction_date')
            ->get();
    }

    /**
     * @return array{total_income: float, total_expense: float}
     */
    public function getTotalsByPeriod(
        string $userId,
        string $startDate,
        string $endDate
    ): array {
        $totals = $this->model
            ->newQuery()
            ->whereIn(
                'wallet_id',
                Wallet::query()
                    ->select('id')
                    ->where('user_id', $userId)
            )
            ->whereDate('transaction_date', '>=', $startDate)
            ->whereDate('transaction_date', '<=', $endDate)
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
        return $this->model
            ->newQuery()
            ->join('categories', 'transactions.category_id', '=', 'categories.id')
            ->whereIn(
                'transactions.wallet_id',
                Wallet::query()
                    ->select('id')
                    ->where('user_id', $userId)
            )
            ->where('transactions.type', 'expense')
            ->whereDate('transactions.transaction_date', '>=', $startDate)
            ->whereDate('transactions.transaction_date', '<=', $endDate)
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
        /** @var Collection<int, SavingsDeposit> $deposits */
        $deposits = SavingsDeposit::query()
            ->with('savingsGoal')
            ->where(function (Builder $query) use ($userId): void {
                $query->whereHas('wallet', fn (Builder $wq) => $wq->where('user_id', $userId))
                    ->orWhere(function (Builder $legacy) use ($userId): void {
                        $legacy->whereNull('wallet_id')
                            ->whereHas('savingsGoal.wishlists', fn (Builder $wlq) => $wlq->where('user_id', $userId));
                    });
            })
            ->whereDate('deposit_date', '>=', $startDate)
            ->whereDate('deposit_date', '<=', $endDate)
            ->orderByDesc('deposit_date')
            ->get();

        return $deposits;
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
            ->where(function (Builder $query) use ($userId): void {
                $query->whereHas('wishlists', fn (Builder $wq) => $wq->where('user_id', $userId))
                    ->orWhereHas('deposits.wallet', fn (Builder $dq) => $dq->where('user_id', $userId));
            })
            ->orderByDesc('updated_at')
            ->get();

        return $goals;
    }

    /**
     * Menghitung total sisa saldo dompet milik user saat ini.
     */
    public function getTotalWalletBalance(string $userId): float
    {
        return (float) Wallet::query()
            ->where('user_id', $userId)
            ->sum('balance');
    }
}
