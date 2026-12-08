<?php

namespace App\Repositories;

use App\Models\Transaction;
use App\Models\Wallet;
use App\Repositories\Contracts\FinancialReportRepositoryInterface;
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
    ): array{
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
                'total_income' =>(float) $totals->total_income,
                'total_expense' => (float) $totals->total_expense,
            ];
        }

        /**
         * @return Collection<int, \Illuminate\Database\Eloquent\Model>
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
}
    