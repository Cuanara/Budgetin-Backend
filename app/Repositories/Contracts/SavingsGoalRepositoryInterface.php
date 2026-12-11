<?php

namespace App\Repositories\Contracts;

use App\Models\SavingsGoal;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends BaseRepositoryInterface<SavingsGoal>
 */
interface SavingsGoalRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * @return Collection<int, SavingsGoal>
     */
    public function getAllByUser(string $userId): Collection;

    /**
     * @param  array<string, mixed>  $data
     */
    public function createForUser(array $data, ?string $userId = null): SavingsGoal;

    public function findByUser(string $id, string $userId): SavingsGoal;

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateForUser(string $id, string $userId, array $data): SavingsGoal;

    public function deleteForUser(string $id, string $userId): bool;
}
