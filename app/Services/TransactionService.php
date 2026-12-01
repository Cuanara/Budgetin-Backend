<?php

namespace App\Services;

use App\Helpers\AuthContextHelper;
use App\Models\Transaction;
use App\Notifications\TransactionSucceed;
use App\Repositories\Contracts\TransactionRepositoryInterface;

class TransactionService extends BaseService
{
    public function __construct(
        protected TransactionRepositoryInterface $transactionRepository
    ) {
        parent::__construct($transactionRepository);
    }

    public function createTransaction(array $data): Transaction
    {
        $userId = AuthContextHelper::userLogin()->id();

        $transaction = $this->transactionRepository->createWithWalletAndSavings($data, $userId);

        $transaction->user->notify(new TransactionSucceed($transaction));

        return $transaction;
    }

    public function getUserTransactions(string $userId, array $filters = [], int $perPage = 20)
    {
        return $this->transactionRepository->filterByUser($userId, $filters, $perPage);
    }

    public function getFilteredTransactions(string $userId, array $filters = [], int $perPage = 20)
    {
        return $this->transactionRepository->filterByUser($userId, $filters, $perPage);
    }
}
