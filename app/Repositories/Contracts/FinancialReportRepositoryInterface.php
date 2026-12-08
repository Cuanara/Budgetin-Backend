<?php

namespace App\Repositories\Contracts;

use Illuminate\Database\Eloquent\Collection;

interface FinancialReportRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * @return Collection<int, \App\Models\Transaction>
     */
    public function getTransactionsByPeriod(
        string $userId,
        string $startDate,
        string $endDate
    ): Collection;

    /**
     * @return array{total_income: float, total_expense: float}
     */
    public function getTotalsByPeriod(
        string $userId,
        string $startDate,
        string $endDate
    ): array;

    /**
     * @return Collection
     */
    public function getExpenseSummaryByCategory(
        string $userId,
        string $startDate,
        string $endDate
    ): Collection;
}