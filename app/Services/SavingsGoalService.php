<?php

namespace App\Services;

use App\Models\SavingsGoal;
use App\Repositories\Contracts\SavingsGoalRepositoryInterface;

/**
 * @extends BaseService<SavingsGoal>
 */
class SavingsGoalService extends BaseService
{
    public function __construct(
        protected SavingsGoalRepositoryInterface $savingsGoalRepository
    ) {
        parent::__construct($savingsGoalRepository);
    }
}
