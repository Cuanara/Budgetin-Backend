<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Wishlist;
use App\Notifications\BudgetAlmostDepleted;
use App\Notifications\WishlistBalanceSufficient;
use App\Repositories\WishlistRepository;

class NotificationTriggerService
{
    private const BUDGET_THRESHOLD = 80;

    public function checkBudgetUsage(string $userId): void
    {
        $now = now('Asia/Jakarta');
        $user = User::find($userId);

        $budget = Budget::where('user_id', $userId)
            ->where('month', $now->month)
            ->where('year', $now->year)
            ->whereHas('allocations')
            ->first();

        if (! $user || ! $budget) {
            return;
        }

        $balance = (float) Wallet::where('user_id', $userId)->where('name', 'Main Wallet')->value('balance');

        $spent = (float) Transaction::whereHas('wallet', fn ($q) => $q->where('user_id', $userId)->where('name', 'Main Wallet'))
            ->where('type', 'expense')
            ->whereYear('transaction_date', $now->year)
            ->whereMonth('transaction_date', $now->month)
            ->sum('amount');

        // Dana bulan ini = sisa saldo + yang sudah dipakai
        $total = $balance + $spent;
        $percent = $total > 0 ? (int) floor($spent / $total * 100) : 0;

        if ($percent < self::BUDGET_THRESHOLD) {
            return;
        }

        // Klaim atomik: sekali per budget per bulan
        $claimed = Budget::whereKey($budget->id)
            ->whereNull('usage_notified_at')
            ->update(['usage_notified_at' => now()]);

        if ($claimed) {
            $user->notify(new BudgetAlmostDepleted($budget, $percent, $balance));
        }
    }

    public function checkWishlistBalance(string $userId): void
    {
        $user = User::find($userId);

        if (! $user) {
            return;
        }

        $balance = (float) Wallet::where('user_id', $userId)
            ->where('name', WishlistRepository::WISHLIST_WALLET_NAME)
            ->value('balance');

        $items = Wishlist::where('user_id', $userId)
            ->where('notify_when_sufficient', true)
            ->whereIn('status', ['delayed', 'pending_decision'])
            ->get();

        foreach ($items as $item) {
            if ($balance < (float) $item->price) {
                // Saldo kurang lagi: boleh dinotifikasi ulang nanti
                Wishlist::whereKey($item->id)->update(['sufficient_notified_at' => null]);

                continue;
            }

            $claimed = Wishlist::whereKey($item->id)
                ->whereNull('sufficient_notified_at')
                ->update(['sufficient_notified_at' => now()]);

            if ($claimed) {
                $user->notify(new WishlistBalanceSufficient($item));
            }
        }
    }

    public function sendDelayReminders(): int
    {
        $tomorrow = now('Asia/Jakarta')->addDay()->toDateString();
        $sent = 0;

        $items = Wishlist::with('user')
            ->where('status', 'delayed')
            ->whereDate('delay_until', $tomorrow)
            ->get();

        foreach ($items as $item) {
            // Sekali per tanggal berakhir, jadi tetap diingatkan kalau masa tunda diulang
            $claimed = Wishlist::whereKey($item->id)
                ->where(fn ($q) => $q->whereNull('reminder_sent_for')->orWhere('reminder_sent_for', '!=', $tomorrow))
                ->update(['reminder_sent_for' => $tomorrow]);

            if ($claimed && $item->user) {
                $item->user->notify(new \App\Notifications\WishlistDelayReminder($item));
                $sent++;
            }
        }

        return $sent;
    }
}
