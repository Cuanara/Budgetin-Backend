<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\BudgetAllocation;
use App\Notifications\BudgetRolloverReminder;
use App\Repositories\Contracts\BudgetRepositoryInterface;
use Carbon\Carbon;

/**
 * @extends BaseService<Budget>
 */
class BudgetService extends BaseService
{
    public function __construct(
        protected BudgetRepositoryInterface $budgetRepository
    ) {
        parent::__construct($budgetRepository);
    }

    public function getBudget(string $userId, ?int $month = null, ?int $year = null): Budget
    {
        $month = $month ?: (int) now()->format('n');
        $year = $year ?: (int) now()->format('Y');

        return $this->budgetRepository->getBudgetWithAllocations($userId, $month, $year);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addAllocation(string $userId, array $data): BudgetAllocation
    {
        return $this->budgetRepository->addAllocation($userId, $data);
    }

    public function deleteAllocation(string $userId, string $allocationId): bool
    {
        return $this->budgetRepository->deleteAllocation($userId, $allocationId);
    }

    /**
     * @return array<string, mixed>
     */
    public function checkRollover(string $userId, ?int $month = null, ?int $year = null): array
    {
        return $this->budgetRepository->checkRollover($userId, $month, $year);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function processRollover(string $userId, array $data): array
    {
        $result = $this->budgetRepository->processRollover($userId, $data);

        rescue(fn () => app(NotificationTriggerService::class)->checkWishlistBalance($userId));

        return $result;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getRolloverHistory(string $userId): array
    {
        return $this->budgetRepository->getRolloverHistory($userId);
    }

    public function notifyPendingRollovers(?int $month = null, ?int $year = null): int
    {
        $prevDate = ($month && $year)
            ? Carbon::createFromDate($year, $month, 1, 'Asia/Jakarta')
            : Carbon::now('Asia/Jakarta')->startOfMonth()->subMonth();

        $prevMonth = (int) $prevDate->month;
        $prevYear = (int) $prevDate->year;

        $budgets = $this->budgetRepository->getUnprocessedRolloverBudgets($prevMonth, $prevYear);
        $sent = 0;

        foreach ($budgets as $budget) {
            if (! $budget->user) {
                continue;
            }

            $totalSpent = $this->budgetRepository->getMonthlySpentTotal((string) $budget->user_id, $prevMonth, $prevYear);
            $remaining = max(0.0, (float) $budget->total_income - $totalSpent);

            if ($remaining <= 0) {
                continue;
            }

            if (! $this->budgetRepository->claimRolloverNotification((string) $budget->id)) {
                continue;
            }

            $budget->user->notify(new BudgetRolloverReminder($budget, $totalSpent, $remaining));
            $sent++;
        }

        return $sent;
    }
}
