<?php

namespace App\Repositories\Contracts;

use App\Models\Transaction;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * @extends BaseRepositoryInterface<Transaction>
 */
interface TransactionRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Transaction>
     */
    public function paginateByUser(string $userId, array $filters = [], int $perPage = 20): LengthAwarePaginator;

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Transaction>
     */
    public function filterByUser(string $userId, array $filters = [], int $perPage = 20): LengthAwarePaginator;

    /**
     * @param  array<string, mixed>  $data
     */
    public function createWithWalletAndSavings(array $data, string $userId): Transaction;
    public function deleteWithWalletAndSavings(
        string $transactionId,
        string $userId
    ): bool;

    public function updateWithWalletAndSavings(string $transactionId, array $data, string $userId):  \App\Models\Transaction;
}
