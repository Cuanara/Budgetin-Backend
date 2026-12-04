<?php

namespace App\Repositories\Contracts;

use App\Models\SavingsGoal;
use App\Models\Wishlist;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends BaseRepositoryInterface<Wishlist>
 */
interface WishlistRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * @return Collection<int, Wishlist>
     */
    public function getAllByUser(string $userId, ?string $tab = null, ?string $sort = null, ?string $category = null): Collection;

    public function getTotalSavedAmountByUser(string $userId): float;

    public function syncExpiredWishlistsForUser(string $userId): void;

    public function findByUser(string $id, string $userId): Wishlist;

    public function findByUserForUpdate(string $id, string $userId): Wishlist;

    public function create(array $data): Wishlist;

    /**
     * @param array<string, mixed> $data
     */
    public function updateWishlist(Wishlist $wishlist, array $data): Wishlist;

    public function deleteWishlist(Wishlist $wishlist): bool;

    public function findOrCreateWishlistSavingsGoal(string $userId): SavingsGoal;

    public function deductSavingsGoalAmount(string $savingsGoalId, string $userId, float $amount): void;

    public function deleteExpiredArchivedWishlists(Carbon $cutoffDate, int $chunkSize = 200): int;
    
    public function chunkDelayEnded(string $date, int $size, callable $callback): bool;

    public function claimPendingDecision(string $id): bool;
}
