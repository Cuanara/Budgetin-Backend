<?php

namespace App\Repositories;

use App\Models\SavingsDeposit;
use App\Models\SavingsGoal;
use App\Models\Wallet;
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
                        ->whereDoesntHave('deposits', fn ($dq) => $dq->whereNotNull('wallet_id'));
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

    public function findOrCreateWalletForUpdate(string $userId): Wallet
    {
        $wallet = Wallet::query()
            ->where('user_id', $userId)
            ->where('name', '!=', WishlistRepository::WISHLIST_WALLET_NAME)
            ->orderByRaw("CASE WHEN name = 'Main Wallet' THEN 0 ELSE 1 END")
            ->lockForUpdate()
            ->first();

        if ($wallet !== null) {
            return $wallet;
        }

        return Wallet::query()->create([
            'user_id' => $userId,
            'name' => 'Main Wallet',
            'balance' => 0,
        ]);
    }

    public function deductWalletBalance(Wallet $wallet, float $amount): Wallet
    {
        $wallet->decrement('balance', $amount);

        return $wallet->refresh();
    }

    public function increaseWishlistWalletBalance(string $userId, float $amount): Wallet
    {
        $wallet = Wallet::query()
            ->where('user_id', $userId)
            ->where('name', WishlistRepository::WISHLIST_WALLET_NAME)
            ->lockForUpdate()
            ->first();

        if ($wallet === null) {
            return Wallet::query()->create([
                'user_id' => $userId,
                'name' => WishlistRepository::WISHLIST_WALLET_NAME,
                'balance' => $amount,
            ]);
        }

        $wallet->increment('balance', $amount);

        return $wallet->refresh();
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
