<?php

namespace App\Repositories;

use App\Exceptions\TransactionException;
use App\Models\Category;
use App\Models\SavingsDeposit;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Repositories\Contracts\TransactionRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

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
        if (! empty($filters['search'])) {
        $keyword = '%'.addcslashes($filters['search'], '%_\\').'%';

        $query->where(function ($q) use ($keyword) {
            $q->where('description', 'like', $keyword)
                ->orWhereHas('category', fn ($c) => $c->where('name', 'like', $keyword));
        });
    }
    
        return $this->filterByUser($userId, $filters, $perPage);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Transaction>
     */
    public function filterByUser(string $userId, array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = $this->model->newQuery()
            ->with('category')
            ->whereIn(
                'wallet_id',
             Wallet::query()->select('id')->where('user_id', $userId)
        );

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
            $source = (string) ($data['source'] ?? 'budget');
            $data['source'] = $source;

            $wallet = $this->resolveWalletForTransaction(
                $userId,
                ! empty($data['wallet_id']) ? (string) $data['wallet_id'] : null,
                $source === 'budget'
            );

            if ($source === 'savings' && $data['type'] === 'income' && ! empty($data['savings_goal_id'])) {
                $goal = SavingsGoal::ownedBy($userId)->whereKey($data['savings_goal_id'])->first();

                if ($goal && $this->isWishlistSavingsGoal($goal)) {
                    $wallet = Wallet::query()
                        ->where('user_id', $userId)
                        ->where('name', WishlistRepository::WISHLIST_WALLET_NAME)
                        ->lockForUpdate()
                        ->first()
                        ?? Wallet::query()->create([
                            'user_id' => $userId,
                            'name' => WishlistRepository::WISHLIST_WALLET_NAME,
                            'balance' => 0,
                        ]);
                }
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
            $type = (string) $data['type'];

            $savingsGoal = null;
            $savingsDeposit = null;

            if ($source === 'savings') {
                if (empty($data['savings_goal_id'])) {
                    throw new TransactionException(
                        'Target tabungan wajib dipilih.',
                        422
                    );
                }

                $savingsGoal = SavingsGoal::ownedBy($userId)
                    ->whereKey($data['savings_goal_id'])
                    ->lockForUpdate()
                    ->first();

                if (! $savingsGoal) {
                    throw new TransactionException(
                        'Target tabungan tidak ditemukan.',
                        404
                    );
                }

                if ($type !== 'income' && $this->isWishlistSavingsGoal($savingsGoal)) {
                    throw new TransactionException(
                        'Target tabungan Wishlist tidak dapat digunakan untuk transaksi tabungan. Gunakan fitur konfirmasi pembelian Wishlist.',
                        422
                    );
                }

                if ($savingsGoal->status === 'cancelled') {
                    throw new TransactionException(
                        'Target tabungan yang dibatalkan tidak dapat digunakan.',
                        422
                    );
                }

                if ($type === 'expense') {
                    if ((float) $savingsGoal->current_amount < $amount) {
                        throw new TransactionException(
                            'Saldo target tabungan tidak mencukupi.',
                            422
                        );
                    }

                    $savingsGoal->decrement('current_amount', $amount);

                    $savingsDeposit = SavingsDeposit::create([
                        'savings_goal_id' => $savingsGoal->id,
                        'wallet_id' => $wallet->id,
                        'amount' => $amount,
                        'type' => 'withdrawal',
                        'deposit_date' => $data['transaction_date'] ?? now()->toDateString(),
                        'notes' => $data['description'] ?? $data['notes'] ?? 'Penarikan tabungan',
                    ]);
                } elseif ($type === 'income') {
                    $savingsGoal->increment('current_amount', $amount);

                    if ($this->isWishlistSavingsGoal($savingsGoal)) {
                        $wallet->increment('balance', $amount);
                    }

                    $savingsDeposit = SavingsDeposit::create([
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
            } else {
                if ($type === 'expense') {
                    if ((float) $wallet->balance < $amount) {
                        throw new TransactionException(
                            'Saldo dompet tidak mencukupi untuk melakukan transaksi ini.',
                            422
                        );
                    }

                    $wallet->decrement('balance', $amount);
                } elseif ($type === 'income') {
                    $wallet->increment('balance', $amount);
                }

                if (! empty($data['savings_goal_id'])) {
                    $savingsGoal = SavingsGoal::ownedBy($userId)
                        ->whereKey($data['savings_goal_id'])
                        ->lockForUpdate()
                        ->first();

                    if (! $savingsGoal) {
                        throw new TransactionException(
                            'Target tabungan tidak ditemukan.',
                            404
                        );
                    }
                }
            }

            $transaction = $this->create($data);

            if ($savingsDeposit) {
                $savingsDeposit->update([
                    'transaction_id' => $transaction->id,
                ]);
            }

            return $transaction;
        });
    }

    public function updateWithWalletAndSavings(string $transactionId, array $data, string $userId): Transaction
    {
        return DB::transaction(function () use ($transactionId, $data, $userId): Transaction {
            $transaction = Transaction::query()
                ->whereKey($transactionId)
                ->whereIn('wallet_id', Wallet::query()->select('id')->where('user_id', $userId))
                ->lockForUpdate()
                ->first();

            if (! $transaction) {
                throw new TransactionException('Transaksi tidak ditemukan.', 404);
            }

            if (array_key_exists('category_id', $data) && $data['category_id'] === null
                && $transaction->source === 'budget' && $transaction->type === 'expense') {
                throw new TransactionException('Kategori wajib diisi untuk pengeluaran.', 422);
            }

            $diff = (float) ($data['amount'] ?? $transaction->amount) - (float) $transaction->amount;
            $delta = round($transaction->type === 'income' ? $diff : -$diff, 2);

            $wallet = Wallet::query()->whereKey($transaction->wallet_id)->lockForUpdate()->firstOrFail();

            if ($transaction->source === 'savings') {
                $goal = SavingsGoal::ownedBy($userId)
                    ->whereKey($transaction->savings_goal_id)->lockForUpdate()->first();
                $deposit = SavingsDeposit::query()
                    ->where('transaction_id', $transaction->id)->lockForUpdate()->first();

                if (! $goal || ! $deposit) {
                    throw new TransactionException('Data tabungan transaksi tidak ditemukan.', 422);
                }

                if ($delta != 0) {
                    if (round((float) $goal->current_amount + $delta, 2) < 0) {
                        throw new TransactionException('Saldo target tabungan tidak mencukupi.', 422);
                    }

                    $goal->increment('current_amount', $delta);

                    if ($wallet->name === WishlistRepository::WISHLIST_WALLET_NAME
                        && $deposit->type === 'deposit' && $this->isWishlistSavingsGoal($goal)) {
                        if (round((float) $wallet->balance + $delta, 2) < 0) {
                            throw new TransactionException('Saldo Wishlist sudah terpakai.', 422);
                        }

                        $wallet->increment('balance', $delta);

                        if ($delta < 0) {
                            \App\Models\Wishlist::where('user_id', $userId)
                                ->where('price', '>', $wallet->balance)
                                ->update(['sufficient_notified_at' => null]);
                        }
                    }

                    $goal->refresh();

                    if ($goal->target_amount > 0 && $goal->current_amount >= $goal->target_amount) {
                        $goal->update(['status' => 'completed']);
                    } elseif ($goal->status === 'completed') {
                        $goal->update(['status' => 'active']);
                    }
                }

                $deposit->update([
                    'amount' => $data['amount'] ?? $deposit->amount,
                    'deposit_date' => $data['transaction_date'] ?? $deposit->deposit_date,
                    'notes' => $data['description'] ?? $data['notes'] ?? $deposit->notes,
                ]);
            } elseif ($delta != 0) {
                if (round((float) $wallet->balance + $delta, 2) < 0) {
                    throw new TransactionException('Saldo dompet tidak mencukupi.', 422);
                }

                $wallet->increment('balance', $delta);
            }

            $transaction->update($data);

            return $transaction->refresh();
        });
    }
    /**
     * Menghapus transaksi dan mengembalikan perubahan saldo.
     */
    public function deleteWithWalletAndSavings(
        string $transactionId,
        string $userId
    ): bool {
        return DB::transaction(function () use ($transactionId, $userId): bool {
            $transaction = Transaction::query()
                ->whereKey($transactionId)
                ->whereIn(
                    'wallet_id',
                    Wallet::query()->select('id')->where('user_id', $userId)
                )
                ->lockForUpdate()
                ->first();

            if (! $transaction) {
                throw new TransactionException(
                    'Transaksi tidak ditemukan.',
                    404
                );
            }

            $amount = (float) $transaction->amount;

            if ($transaction->source === 'savings') {
                $savingsDeposit = SavingsDeposit::query()
                    ->where('transaction_id', $transaction->id)
                    ->lockForUpdate()
                    ->first();

                if (! $savingsDeposit) {
                    throw new TransactionException(
                        'Riwayat transaksi tabungan tidak ditemukan.',
                        422
                    );
                }

                $savingsGoal = SavingsGoal::ownedBy($userId)
                    ->whereKey($transaction->savings_goal_id)
                    ->lockForUpdate()
                    ->first();

                if (! $savingsGoal) {
                    throw new TransactionException(
                        'Target tabungan tidak ditemukan.',
                        404
                    );
                }

                if ($savingsDeposit->type === 'deposit') {
                    if ((float) $savingsGoal->current_amount < $amount) {
                        throw new TransactionException(
                            'Transaksi tidak dapat dihapus karena saldo target tabungan tidak mencukupi untuk pengembalian.',
                            422
                        );
                    }

                    $savingsGoal->decrement('current_amount', $amount);

                    $wallet = Wallet::query()->whereKey($transaction->wallet_id)->lockForUpdate()->first();

                    if ($wallet && $wallet->name === WishlistRepository::WISHLIST_WALLET_NAME
                        && $this->isWishlistSavingsGoal($savingsGoal)) {
                        if ((float) $wallet->balance < $amount) {
                            throw new TransactionException(
                                'Transaksi tidak dapat dihapus karena saldo Wishlist sudah terpakai.',
                                422
                            );
                        }

                        $wallet->decrement('balance', $amount);

                        // Barang yang saldonya jadi kurang boleh dinotifikasi lagi nanti
                        \App\Models\Wishlist::where('user_id', $userId)
                            ->where('price', '>', $wallet->balance)
                            ->update(['sufficient_notified_at' => null]);
                    }
                } elseif ($savingsDeposit->type === 'withdrawal') {
                    $savingsGoal->increment('current_amount', $amount);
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

                $savingsDeposit->delete();
            } else {
                $wallet = Wallet::query()
                    ->whereKey($transaction->wallet_id)
                    ->lockForUpdate()
                    ->first();

                if (! $wallet) {
                    throw new TransactionException(
                        'Wallet transaksi tidak ditemukan.',
                        404
                    );
                }

                if ($transaction->type === 'expense') {
                    $wallet->increment('balance', $amount);
                } elseif ($transaction->type === 'income') {
                    if ((float) $wallet->balance < $amount) {
                        throw new TransactionException(
                            'Transaksi tidak dapat dihapus karena saldo wallet tidak mencukupi untuk pengembalian.',
                            422
                        );
                    }

                    $wallet->decrement('balance', $amount);
                }
            }

            return (bool) $transaction->delete();
        });
    }

    /**
     * Menentukan wallet pemilik transaksi (saldo hanya dikunci jika akan dimutasi).
     *
     * @throws TransactionException
     */
    private function resolveWalletForTransaction(
        string $userId,
        ?string $walletId,
        bool $lockForMutation
    ): Wallet {
        if ($walletId !== null && $walletId !== '') {
            $query = Wallet::query()
                ->whereKey($walletId)
                ->where('user_id', $userId);

            if ($lockForMutation) {
                $query->lockForUpdate();
            }

            $wallet = $query->first();

            if (! $wallet) {
                throw new TransactionException(
                    'Dompet tidak ditemukan atau bukan milik Anda.',
                    404
                );
            }

            return $wallet;
        }

        $query = Wallet::query()
            ->where('user_id', $userId)
            ->where('name', '!=', WishlistRepository::WISHLIST_WALLET_NAME)
            ->orderByRaw("CASE WHEN name = 'Main Wallet' THEN 0 ELSE 1 END")
            ->orderBy('created_at');

        if ($lockForMutation) {
            $query->lockForUpdate();
        }

        $wallet = $query->first();

        if ($wallet) {
            return $wallet;
        }

        return Wallet::query()->create([
            'user_id' => $userId,
            'name' => 'Main Wallet',
            'balance' => 0,
        ]);
    }

    private function isWishlistSavingsGoal(SavingsGoal $savingsGoal): bool
    {
        return strtolower(trim((string) $savingsGoal->name)) === 'wishlist'
            || $savingsGoal->wishlists()->exists();
    }
}
