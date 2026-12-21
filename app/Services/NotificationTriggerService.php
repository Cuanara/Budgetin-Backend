<?php

namespace App\Services;

use App\Notifications\BudgetAlmostDepleted;
use App\Notifications\WishlistBalanceSufficient;
use App\Notifications\WishlistDelayReminder;
use App\Repositories\Contracts\NotificationTriggerRepositoryInterface;

class NotificationTriggerService
{
    private const BUDGET_THRESHOLD = 80;

    public function __construct(
        private NotificationTriggerRepositoryInterface $notificationTriggerRepository
    ) {}

    public function checkBudgetUsage(string $userId): void
    {
        $now = now('Asia/Jakarta');

        $user = $this->notificationTriggerRepository->findUser($userId);

        $budget = $this->notificationTriggerRepository
            ->getBudgetWithAllocationsForMonth(
                $userId,
                $now->month,
                $now->year
            );

        if (! $user || ! $budget) {
            return;
        }

        $balance = $this->notificationTriggerRepository
            ->getMainWalletBalance($userId);

        $spent = $this->notificationTriggerRepository
            ->getMainWalletSpentTotal(
                $userId,
                $now->month,
                $now->year
            );

        // Dana bulan ini = sisa saldo + yang sudah dipakai
        $total = $balance + $spent;
        $percent = $total > 0
            ? (int) floor($spent / $total * 100)
            : 0;

        if ($percent < self::BUDGET_THRESHOLD) {
            return;
        }

        // Klaim atomik: sekali per budget per bulan
        $claimed = $this->notificationTriggerRepository
            ->claimBudgetUsageNotification($budget->id);

        if ($claimed) {
            $user->notify(
                new BudgetAlmostDepleted($budget, $percent, $balance)
            );
        }
    }

    public function checkWishlistBalance(string $userId): void
    {
        $user = $this->notificationTriggerRepository->findUser($userId);

        if (! $user) {
            return;
        }

        $balance = $this->notificationTriggerRepository
            ->getWishlistWalletBalance($userId);

        $items = $this->notificationTriggerRepository
            ->getNotifiableWishlists($userId);

        foreach ($items as $item) {
            if ($balance < (float) $item->price) {
                // Saldo kurang lagi: boleh dinotifikasi ulang nanti
                $this->notificationTriggerRepository
                    ->resetWishlistSufficientNotification($item->id);

                continue;
            }

            $claimed = $this->notificationTriggerRepository
                ->claimWishlistSufficientNotification($item->id);

            if ($claimed) {
                $user->notify(new WishlistBalanceSufficient($item));
            }
        }
    }

    public function sendDelayReminders(): int
    {
        $tomorrow = now('Asia/Jakarta')->addDay()->toDateString();
        $sent = 0;

        $items = $this->notificationTriggerRepository
            ->getWishlistsForDelayReminder($tomorrow);

        foreach ($items as $item) {
            // Sekali per tanggal berakhir, termasuk jika masa tunda diulang
            $claimed = $this->notificationTriggerRepository
                ->claimWishlistDelayReminder($item->id, $tomorrow);

            if ($claimed && $item->user) {
                $item->user->notify(new WishlistDelayReminder($item));
                $sent++;
            }
        }

        return $sent;
    }
}
