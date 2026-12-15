<?php

namespace App\Repositories;

use App\Models\SavingsGoal;
use App\Models\Wishlist;
use App\Repositories\Contracts\SavingsGoalRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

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
    public function createForUser(array $data, ?string $userId = null): SavingsGoal
    {
        $goal = new SavingsGoal($data);

        if ($userId !== null && $this->hasUserIdColumn()) {
            $goal->setAttribute('user_id', $userId);
        }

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
        $query = $this->model->newQuery();

        if ($this->hasUserIdColumn()) {
            return $query->where('user_id', $userId);
        }

        return $query->where(function (Builder $builder) use ($userId): void {
            $builder->whereHas('wishlists', fn (Builder $wq) => $wq->where('user_id', $userId))
                ->orWhereHas('deposits.wallet', fn (Builder $dq) => $dq->where('user_id', $userId))
                ->orWhere(function (Builder $standalone): void {
                    $standalone->whereDoesntHave('wishlists')
                        ->whereDoesntHave('deposits', fn (Builder $dq) => $dq->whereNotNull('wallet_id'));
                });
        });
    }

    private function hasUserIdColumn(): bool
    {
        return Schema::hasColumn('savings_goals', 'user_id');
    }
}
