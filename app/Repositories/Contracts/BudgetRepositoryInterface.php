<?php

namespace App\Repositories\Contracts;

use App\Models\Budget;
use App\Models\BudgetAllocation;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends BaseRepositoryInterface<Budget>
 */
interface BudgetRepositoryInterface extends BaseRepositoryInterface
{
    public function getOrCreateBudget(string $userId, int $month, int $year): Budget;

    public function getBudgetWithAllocations(string $userId, int $month, int $year): Budget;

    public function addAllocation(string $userId, array $data): BudgetAllocation;

    public function deleteAllocation(string $userId, string $allocationId): bool;

    /**
     * Check if the previous month's budget has remaining funds to roll over.
     *
     * @return array<string, mixed>
     */
    public function checkRollover(string $userId, ?int $month = null, ?int $year = null): array;

    /**
     * Process rollover allocation for remaining budget from previous month.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function processRollover(string $userId, array $data): array;

    /**
     * Get unprocessed budgets for a specific month/year for reminder notifications.
     *
     * @return Collection<int, Budget>
     */
    public function getUnprocessedRolloverBudgets(int $month, int $year): Collection;

    public function claimRolloverNotification(string $budgetId): bool;

    public function getMonthlySpentTotal(string $userId, int $month, int $year): float;

    /**
     * Get rollover history for the user.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getRolloverHistory(string $userId): array;
}
