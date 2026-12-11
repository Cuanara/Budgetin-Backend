<?php

namespace App\Repositories;

use App\Models\SavingsDeposit;
use App\Models\SavingsGoal;
use App\Repositories\Contracts\SavingsDepositRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class SavingsDepositRepository implements SavingsDepositRepositoryInterface
{
    /**
     * @return Collection<int, SavingsDeposit>
     */
    public function getAllBySavingsGoal(SavingsGoal $savingsGoal): Collection
    {
        return $savingsGoal->deposits()
            ->latest('deposit_date')
            ->get();
    }

    public function findSavingsGoalForUpdate(
        string $id,
        string $userId
    ): SavingsGoal {
        return SavingsGoal::where(function ($q) use ($userId) {
            $q->whereHas('wishlists', fn ($wq) => $wq->where('user_id', $userId))
                ->orWhereHas('deposits.wallet', fn ($dq) => $dq->where('user_id', $userId))
                ->orWhere(function ($standalone) {
                    $standalone->whereDoesntHave('wishlists')
                        ->whereDoesntHave('deposits');
                });
        })
            ->lockForUpdate()
            ->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(
        SavingsGoal $savingsGoal,
        array $data
    ): SavingsDeposit {
        return $savingsGoal->deposits()->create($data);
    }

    public function increaseSavingsGoalAmount(
        SavingsGoal $savingsGoal,
        float $amount
    ): SavingsGoal {
        $savingsGoal->increment('current_amount', $amount);

        return $savingsGoal->refresh();
    }

    public function completeSavingsGoal(
        SavingsGoal $savingsGoal
    ): SavingsGoal {
        $savingsGoal->update([
            'status' => 'completed',
        ]);

        return $savingsGoal->refresh();
    }
}
