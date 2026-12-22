<?php

namespace App\Services;

use App\Exceptions\TransactionException;
use App\Helpers\AuthContextHelper;
use App\Models\Transaction;
use App\Notifications\TransactionSucceed;
use App\Repositories\Contracts\TransactionRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * @extends BaseService<Transaction>
 */
class TransactionService extends BaseService
{
    public function __construct(
        protected TransactionRepositoryInterface $transactionRepository
    ) {
        parent::__construct($transactionRepository);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws TransactionException
     */
    public function createTransaction(array $data): Transaction
    {
        $userId = AuthContextHelper::userLogin()->id();

        if ($userId === null) {
            throw new TransactionException('Unauthenticated', 401);
        }

        $transaction = $this->transactionRepository->createWithWalletAndSavings($data, (string) $userId);

        $transaction->user->notify(new TransactionSucceed($transaction));

        rescue(fn () => app(NotificationTriggerService::class)->checkBudgetUsage((string) $userId));
        rescue(fn () => app(NotificationTriggerService::class)->checkWishlistBalance((string) $userId));

        return $transaction;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Transaction>
     */
    public function getFilteredTransactions(string $userId, array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        return $this->transactionRepository->filterByUser($userId, $filters, $perPage);
    }

    public function updateTransaction(string $transactionId, array $data): Transaction
    {
        $userId = AuthContextHelper::userLogin()->id();

        if ($userId === null) {
            throw new TransactionException('Unauthenticated', 401);
        }

        $transaction = $this->transactionRepository->updateWithWalletAndSavings($transactionId, $data, (string) $userId);

        rescue(fn () => app(NotificationTriggerService::class)->checkBudgetUsage((string) $userId));
        rescue(fn () => app(NotificationTriggerService::class)->checkWishlistBalance((string) $userId));

        return $transaction;
    }

    public function deleteTransaction(string $transactionId): bool
    {
    $userId = AuthContextHelper::userLogin()->id();

    if ($userId === null) {
        throw new TransactionException('Unauthenticated', 401);
    }

    return $this->transactionRepository->deleteWithWalletAndSavings(
        $transactionId,
        (string) $userId
    );
}
}
