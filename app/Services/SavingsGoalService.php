<?php

namespace App\Services;

use App\Helpers\AuthContextHelper;
use App\Models\SavingsGoal;
use App\Repositories\Contracts\SavingsGoalRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class SavingsGoalService
{
    public function __construct(
        protected SavingsGoalRepositoryInterface $savingsGoalRepository
    ) {}

    /**
     * @return Collection<int, SavingsGoal>
     */
    public function getAll(): Collection
    {
        return $this->savingsGoalRepository->getAllByUser($this->currentUserId());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): SavingsGoal
    {
        $data['current_amount'] = $data['current_amount'] ?? 0;
        $data['status'] = $data['status'] ?? 'active';

        return $this->savingsGoalRepository->createForUser(
            $data,
            $this->currentUserId()
        );
    }

    public function getById(string $id): SavingsGoal
    {
        return $this->savingsGoalRepository->findByUser($id, $this->currentUserId());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(string $id, array $data): SavingsGoal
    {
        return $this->savingsGoalRepository->updateForUser(
            $id,
            $this->currentUserId(),
            $data
        );
    }

    public function delete(string $id): bool
    {
        return $this->savingsGoalRepository->deleteForUser($id, $this->currentUserId());
    }

    private function currentUserId(): string
    {
        return (string) AuthContextHelper::userLogin()->id();
    }
}
