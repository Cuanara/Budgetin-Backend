<?php

namespace App\Repositories\Contracts;

use App\Models\SavingsDeposit;
use App\Models\SavingsGoal;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\Collection;

interface SavingsDepositRepositoryInterface
{
    /**
     * @return Collection<int, SavingsDeposit>
     */
    public function getAllBySavingsGoal(SavingsGoal $savingsGoal): Collection;

    public function findSavingsGoalForUpdate(
        string $id,
        string $userId
    ): SavingsGoal;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(
        SavingsGoal $savingsGoal,
        array $data
    ): SavingsDeposit;

    public function findOrCreateWalletForUpdate(string $userId): Wallet;

    public function deductWalletBalance(Wallet $wallet, float $amount): Wallet;

    public function increaseWishlistWalletBalance(string $userId, float $amount): Wallet;

    public function increaseSavingsGoalAmount(
        SavingsGoal $savingsGoal,
        float $amount
    ): SavingsGoal;

    public function completeSavingsGoal(
        SavingsGoal $savingsGoal
    ): SavingsGoal;
}
