<?php

namespace App\Services;

use App\Helpers\AuthContextHelper;
use App\Models\SavingsGoal;
use App\Repositories\Contracts\SavingsGoalRepositoryInterface;
use App\Repositories\Contracts\WishlistRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class SavingsGoalService
{
    public function __construct(
        protected SavingsGoalRepositoryInterface $savingsGoalRepository,
        protected WishlistRepositoryInterface $wishlistRepository
    ) {}

    /**
     * @return Collection<int, SavingsGoal>
     */
    public function getAll(): Collection
    {
        $userId = $this->currentUserId();
        $goals = $this->savingsGoalRepository->getAllByUser($userId);
        $wishlistWalletBalance = (float) $this->wishlistRepository
            ->getOrCreateWishlistWallet($userId)
            ->balance;

        foreach ($goals as $goal) {
            if ($goal->relationLoaded('wishlists')) {
                foreach ($goal->wishlists as $wishlist) {
                    $wishlist->setAttribute('wishlist_wallet_balance', $wishlistWalletBalance);
                }
            }
        }

        return $goals;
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
        $userId = $this->currentUserId();
        $goal = $this->savingsGoalRepository->findByUser($id, $userId);

        if ($goal->relationLoaded('wishlists') && $goal->wishlists->isNotEmpty()) {
            $wishlistWalletBalance = (float) $this->wishlistRepository
                ->getOrCreateWishlistWallet($userId)
                ->balance;

            foreach ($goal->wishlists as $wishlist) {
                $wishlist->setAttribute('wishlist_wallet_balance', $wishlistWalletBalance);
            }
        }

        return $goal;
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
