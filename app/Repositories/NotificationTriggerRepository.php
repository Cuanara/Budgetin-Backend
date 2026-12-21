<?php

namespace App\Repositories;

use App\Models\Budget;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Wishlist;
use App\Repositories\Contracts\NotificationTriggerRepositoryInterface;
use Illuminate\Support\Collection;

class NotificationTriggerRepository extends BaseRepository implements NotificationTriggerRepositoryInterface
{
    protected function model(): string
    {
        return Wishlist::class;
    }

    public function findUser(string $userId): ?User
    {
        return User::find($userId);
    }

    public function getBudgetWithAllocationsForMonth(
        string $userId,
        int $month,
        int $year
    ): ?Budget {
        return Budget::where('user_id', $userId)
            ->where('month', $month)
            ->where('year', $year)
            ->whereHas('allocations')
            ->first();
    }

    public function getMainWalletBalance(string $userId): float
    {
        return (float) Wallet::where('user_id', $userId)
            ->where('name', 'Main Wallet')
            ->value('balance');
    }

    public function getMainWalletSpentTotal(
        string $userId,
        int $month,
        int $year
    ): float {
        return (float) Transaction::whereHas(
            'wallet',
            fn ($query) => $query
                ->where('user_id', $userId)
                ->where('name', 'Main Wallet')
        )
            ->where('type', 'expense')
            ->whereYear('transaction_date', $year)
            ->whereMonth('transaction_date', $month)
            ->sum('amount');
    }

    public function claimBudgetUsageNotification(string $budgetId): bool
    {
        return Budget::whereKey($budgetId)
            ->whereNull('usage_notified_at')
            ->update(['usage_notified_at' => now()]) > 0;
    }

    public function getWishlistWalletBalance(string $userId): float
    {
        return (float) Wallet::where('user_id', $userId)
            ->where('name', 'Wishlist Wallet')
            ->value('balance');
    }

    public function getNotifiableWishlists(string $userId): Collection
    {
        return Wishlist::where('user_id', $userId)
            ->where('notify_when_sufficient', true)
            ->whereIn('status', ['delayed', 'pending_decision'])
            ->get();
    }

    public function resetWishlistSufficientNotification(string $wishlistId): void
    {
        Wishlist::whereKey($wishlistId)
            ->update(['sufficient_notified_at' => null]);
    }

    public function claimWishlistSufficientNotification(string $wishlistId): bool
    {
        return Wishlist::whereKey($wishlistId)
            ->whereNull('sufficient_notified_at')
            ->update(['sufficient_notified_at' => now()]) > 0;
    }

    public function getWishlistsForDelayReminder(string $tomorrow): Collection
    {
        return Wishlist::with('user')
            ->where('status', 'delayed')
            ->whereDate('delay_until', $tomorrow)
            ->get();
    }

    public function claimWishlistDelayReminder(
        string $wishlistId,
        string $date
    ): bool {
        return Wishlist::whereKey($wishlistId)
            ->where(function ($query) use ($date) {
                $query->whereNull('reminder_sent_for')
                    ->orWhere('reminder_sent_for', '!=', $date);
            })
            ->update(['reminder_sent_for' => $date]) > 0;
    }
}