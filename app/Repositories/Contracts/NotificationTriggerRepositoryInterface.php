<?php

namespace App\Repositories\Contracts;

use App\Models\Budget;
use App\Models\User;
use Illuminate\Support\Collection;

interface NotificationTriggerRepositoryInterface
{
    public function findUser(string $userId): ?User;

    public function getBudgetWithAllocationsForMonth(
        string $userId,
        int $month,
        int $year
    ): ?Budget;

    public function getMainWalletBalance(string $userId): float;

    public function getMainWalletSpentTotal(
        string $userId,
        int $month,
        int $year
    ): float;

    public function claimBudgetUsageNotification(string $budgetId): bool;

    public function getWishlistWalletBalance(string $userId): float;

    public function getNotifiableWishlists(string $userId): Collection;

    public function resetWishlistSufficientNotification(string $wishlistId): void;

    public function claimWishlistSufficientNotification(string $wishlistId): bool;

    public function getWishlistsForDelayReminder(string $tomorrow): Collection;

    public function claimWishlistDelayReminder(
        string $wishlistId,
        string $date
    ): bool;
}