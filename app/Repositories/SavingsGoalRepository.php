<?php

namespace App\Repositories;

use App\Models\SavingsGoal;
use App\Repositories\Contracts\SavingsGoalRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends BaseRepository<SavingsGoal>
 */
class SavingsGoalRepository extends BaseRepository implements SavingsGoalRepositoryInterface
{
    protected function model(): string
    {
        return SavingsGoal::class;
    }
}
