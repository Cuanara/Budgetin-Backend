<?php

namespace App\Repositories;

use App\Models\SavingsGoal;
use App\Models\Wishlist;
use App\Repositories\Contracts\SavingsGoalRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @extends BaseRepository<SavingsGoal>
 */
class SavingsGoalRepository extends BaseRepository implements SavingsGoalRepositoryInterface
{
    protected function model(): string
    {
        return SavingsGoal::class;
    }

    /**
     * @return Collection<int, SavingsGoal>
     */
    public function getAllByUser(string $userId): Collection
    {
        /** @var Collection<int, SavingsGoal> $goals */
        $goals = $this->scopedForUser($userId)
            ->with([
                'wishlists' => function (HasMany $query) use ($userId): void {
                    /** @var HasMany<Wishlist, SavingsGoal> $query */
                    $query->where('user_id', $userId)
                        ->where('in_savings', true)
                        ->whereNotIn('status', ['archived', 'cancelled']);
                },
            ])
            ->latest()
            ->get();

        return $goals;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createForUser(array $data, string $userId): SavingsGoal
    {
        $goal = new SavingsGoal($data);
        $goal->setAttribute('user_id', $userId);
        $goal->save();

        return $goal->refresh();
    }

    public function findByUser(string $id, string $userId): SavingsGoal
    {
        /** @var SavingsGoal $goal */
        $goal = $this->scopedForUser($userId)
            ->with(['wishlists', 'deposits'])
            ->findOrFail($id);

        return $goal;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateForUser(string $id, string $userId, array $data): SavingsGoal
    {
        $goal = $this->findByUser($id, $userId);
        $goal->update($data);

        return $goal->refresh();
    }

    public function deleteForUser(string $id, string $userId): bool
    {
        $goal = $this->findByUser($id, $userId);

        return (bool) $goal->delete();
    }

    /**
     * @return Builder<SavingsGoal>
     */
    private function scopedForUser(string $userId): Builder
    {
        return $this->model->newQuery()
            ->where('user_id', $userId);
    }
}
