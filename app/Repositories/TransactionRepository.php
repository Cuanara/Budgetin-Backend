<?php

namespace App\Repositories;

use App\Exceptions\TransactionException;
use App\Models\Category;
use App\Models\SavingsDeposit;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Repositories\Contracts\TransactionRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @extends BaseRepository<Transaction>
 */
class TransactionRepository extends BaseRepository implements TransactionRepositoryInterface
{
    protected function model(): string
    {
        return Transaction::class;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Transaction>
     */
    public function paginateByUser(string $userId, array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        return $this->filterByUser($userId, $filters, $perPage);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Transaction>
     */
    public function filterByUser(string $userId, array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = $this->model->newQuery()->whereIn('wallet_id', Wallet::query()->select('id')->where('user_id', $userId));

        if (! empty($filters['start_date'])) {
            $query->whereDate('transaction_date', '>=', $filters['start_date']);
        }

        if (! empty($filters['end_date'])) {
            $query->whereDate('transaction_date', '<=', $filters['end_date']);
        }

        if (! empty($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }

        if (! empty($filters['wallet_id'])) {
            $query->where('wallet_id', $filters['wallet_id']);
        }

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        return $query->orderByDesc('transaction_date')->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createWithWalletAndSavings(array $data, string $userId): Transaction
    {
        return DB::transaction(function () use ($data, $userId): Transaction {
           $source = $data['source'] ?? 'budget';

            $walletName = $source === 'savings'
                ? 'Tabungan'
                : 'Main Wallet';

            $wallet = Wallet::where('user_id', $userId)
                ->where('name', $walletName)
                ->lockForUpdate()
                ->first();

            if (! $wallet) {
                $wallet = Wallet::create([
                    'user_id' => $userId,
                    'name' => $walletName,
                    'balance' => 0,
                ]);
            }

            if (
                ! empty($data['wallet_id'])
                && $data['wallet_id'] !== $wallet->id
            ) {
                throw new TransactionException(
                    'Wallet tidak sesuai dengan sumber transaksi.',
                    422
                );
            }

           $data['wallet_id'] = $wallet->id;

                $duplicateQuery = Transaction::query()
                    ->where('wallet_id', $wallet->id)
                    ->where('type', $data['type'])
                    ->where('source', $source)
                    ->where('amount', $data['amount'])
                    ->where('created_at', '>=', now()->subMinute());

                if (empty($data['category_id'])) {
                    $duplicateQuery->whereNull('category_id');
                } else {
                    $duplicateQuery->where('category_id', $data['category_id']);
                }

                if (empty($data['savings_goal_id'])) {
                    $duplicateQuery->whereNull('savings_goal_id');
                } else {
                    $duplicateQuery->where('savings_goal_id', $data['savings_goal_id']);
                }

                if ($duplicateQuery->exists()) {
                    throw new TransactionException(
                        'Transaksi yang sama sudah tercatat dalam 1 menit terakhir.',
                        422
                    );
                }

                $amount = (float) $data['amount'];
                $type = $data['type'];

            if ($type === 'expense') {
                if ((float) $wallet->balance < $amount) {
                    throw new TransactionException('Saldo dompet tidak mencukupi untuk melakukan transaksi ini.', 422);
                }
                $wallet->decrement('balance', $amount);
            } elseif ($type === 'income') {
                $wallet->increment('balance', $amount);
            }

           $savingsGoal = null;

            if (! empty($data['savings_goal_id'])) {
                $savingsGoal = SavingsGoal::ownedBy($userId)
                    ->whereKey($data['savings_goal_id'])
                    ->lockForUpdate()
                    ->first();

                if (! $savingsGoal) {
                    throw new TransactionException('Target tabungan tidak ditemukan.', 404);
                }
            }

            if ($source === 'savings') {
                if (! $savingsGoal) {
                    throw new TransactionException('Target tabungan wajib dipilih.', 422);
                }

                if ($type === 'expense') {
                    if ((float) $savingsGoal->current_amount < $amount) {
                        throw new TransactionException('Saldo target tabungan tidak mencukupi.', 422);
                    }

                    $savingsGoal->decrement('current_amount', $amount);

                    SavingsDeposit::create([
                        'savings_goal_id' => $savingsGoal->id,
                        'wallet_id' => $wallet->id,
                        'amount' => $amount,
                        'type' => 'withdrawal',
                        'deposit_date' => $data['transaction_date'] ?? now()->toDateString(),
                        'notes' => $data['description'] ?? $data['notes'] ?? 'Penarikan tabungan',
                    ]);
                } elseif ($type === 'income') {
                    $savingsGoal->increment('current_amount', $amount);

                    SavingsDeposit::create([
                        'savings_goal_id' => $savingsGoal->id,
                        'wallet_id' => $wallet->id,
                        'amount' => $amount,
                        'type' => 'deposit',
                        'deposit_date' => $data['transaction_date'] ?? now()->toDateString(),
                        'notes' => $data['description'] ?? $data['notes'] ?? 'Setoran tabungan',
                    ]);
                }

                $savingsGoal->refresh();

                if (
                    $savingsGoal->target_amount > 0
                    && $savingsGoal->current_amount >= $savingsGoal->target_amount
                ) {
                    $savingsGoal->update(['status' => 'completed']);
                } elseif ($savingsGoal->status === 'completed') {
                    $savingsGoal->update(['status' => 'active']);
                }
            }
            unset($data['savings_goal_id']);

            return $this->create($data);
        });
    }

    /**
     * @return Builder<SavingsGoal>
     */
    private function scopedSavingsGoalQuery(string $userId): Builder
    {
        $query = SavingsGoal::query();

        if (Schema::hasColumn('savings_goals', 'user_id')) {
            return $query->where('user_id', $userId);
        }

        return $query->where(function (Builder $builder) use ($userId): void {
            $builder->whereHas('wishlists', fn (Builder $wq) => $wq->where('user_id', $userId))
                ->orWhereHas('deposits.wallet', fn (Builder $dq) => $dq->where('user_id', $userId))
                ->orWhere(function (Builder $standalone): void {
                    $standalone->whereDoesntHave('wishlists')
                        ->whereDoesntHave('deposits', fn (Builder $dq) => $dq->whereNotNull('wallet_id'));
                });
        });
    }
}
