<?php

namespace App\Repositories;

use App\Models\SavingsGoal;
use App\Models\Wallet;
use App\Models\Wishlist;
use App\Repositories\Contracts\WishlistRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends BaseRepository<Wishlist>
 */
class WishlistRepository extends BaseRepository implements WishlistRepositoryInterface
{
    public const WISHLIST_WALLET_NAME = 'Wishlist';

    protected function model(): string
    {
        return Wishlist::class;
    }

    public function getOrCreateWishlistWallet(string $userId, bool $lockForUpdate = false): Wallet
    {
        $query = Wallet::query()
            ->where('user_id', $userId)
            ->where('name', self::WISHLIST_WALLET_NAME);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $wallet = $query->first();

        if ($wallet !== null) {
            return $wallet;
        }

        return Wallet::query()->create([
            'user_id' => $userId,
            'name' => self::WISHLIST_WALLET_NAME,
            'balance' => 0,
        ]);
    }

    public function deductWishlistWalletBalance(Wallet $wallet, float $amount): Wallet
    {
        $newBalance = max(0.0, (float) $wallet->balance - $amount);
        $wallet->balance = $newBalance;
        $wallet->save();

        return $wallet->refresh();
    }

    public function syncExpiredWishlistsForUser(string $userId): void
    {
        $todayWib = Carbon::today('Asia/Jakarta')->toDateString();

         // Status wishlist kedaluwarsa diproses oleh notifyEndedDelays()
         // agar perubahan status selalu disertai pengiriman notifikasi.
        Wishlist::with('user')
            ->where('user_id', $userId)
            ->where('status', 'delayed')
            ->whereNotNull('delay_until')
            ->whereDate('delay_until', '<=', $todayWib)
            ->get()
            ->each(function (Wishlist $wishlist) {
                if ($this->claimPendingDecision($wishlist->id) && $wishlist->user) {
                    $wishlist->status = 'pending_decision';
                    $wishlist->user->notify(new \App\Notifications\WishlistDelayEnded($wishlist));
                }
            });
    }

    /**
     * @return Collection<int, Wishlist>
     */
    public function getAllByUser(
        string $userId,
        ?string $tab = null,
        ?string $sort = null,
        ?string $category = null,
        ?string $search = null,
        ?string $filter = null
    ): Collection {
        $query = Wishlist::where('user_id', $userId);

        if ($tab === 'archived') {
            $query->where('status', 'archived');
        } elseif ($tab === 'bought') {
            $query->where('status', 'bought');
        } elseif ($tab === 'active' || $tab === null) {
            // Sesuai desain halaman Wishlist: tab Aktif menampilkan delayed, pending_decision, dan Tercapai (bought)
            $query->whereIn('status', ['delayed', 'pending_decision', 'bought']);
        }

        if ($category !== null && trim($category) !== '') {
            $query->where('category', $category);
        }

        if ($search !== null && trim($search) !== '') {
            $query->where('item_name', 'like', '%'.trim($search).'%');
        }

        match ($filter) {
            'delay_not_ended' => $query->where('status', 'delayed'),
            'delay_ended' => $query->where('status', 'pending_decision'),
            'achieved' => $query->where('status', 'bought'),
            'not_achieved' => $query->whereIn('status', ['delayed', 'pending_decision']),
            default => null,
        };

        match ($sort) {
            'oldest' => $query->orderBy('created_at', 'asc'),
            'price_asc' => $query->orderBy('price', 'asc'),
            'price_desc' => $query->orderBy('price', 'desc'),
            'delay_asc' => $query->orderByRaw('CASE WHEN delay_until IS NULL THEN 1 ELSE 0 END, delay_until ASC'),
            'delay_desc' => $query->orderByRaw('CASE WHEN delay_until IS NULL THEN 1 ELSE 0 END, delay_until DESC'),
            'progress_desc' => $query->orderByRaw('CASE WHEN price > 0 THEN price ELSE 999999999999 END ASC'),
            default => $query->orderByRaw("CASE WHEN status = 'bought' THEN 1 ELSE 0 END ASC")->orderBy('created_at', 'desc'),
        };

        return $query->get();
    }

    /**
     * @return array{active_count: int, archived_count: int, expired_count: int, total_active_target: float, total_archived_amount: float}
     */
    public function getSummaryMetricsByUser(string $userId): array
    {
        $activeCount = Wishlist::where('user_id', $userId)
            ->whereIn('status', ['delayed', 'pending_decision', 'bought'])
            ->count();

        $archivedCount = Wishlist::where('user_id', $userId)
            ->where('status', 'archived')
            ->count();

        $expiredCount = Wishlist::where('user_id', $userId)
            ->where('status', 'pending_decision')
            ->count();

        $totalActiveTarget = (float) Wishlist::where('user_id', $userId)
            ->whereIn('status', ['delayed', 'pending_decision'])
            ->sum('price');

        $totalArchivedAmount = (float) Wishlist::where('user_id', $userId)
            ->where('status', 'archived')
            ->sum('price');

        return [
            'active_count' => $activeCount,
            'archived_count' => $archivedCount,
            'expired_count' => $expiredCount,
            'total_active_target' => $totalActiveTarget,
            'total_archived_amount' => $totalArchivedAmount,
        ];
    }

    public function getTotalSavedAmountByUser(string $userId): float
    {
        return (float) $this->getOrCreateWishlistWallet($userId)->balance;
    }

    public function findByUser(string $id, string $userId): Wishlist
    {
        return Wishlist::where('user_id', $userId)->findOrFail($id);
    }

    public function findByUserForUpdate(string $id, string $userId): Wishlist
    {
        return Wishlist::where('user_id', $userId)
            ->lockForUpdate()
            ->findOrFail($id);
    }

    public function create(array $data): Wishlist
    {
        $userId = $data['user_id'];
        unset($data['user_id']);

        $wishlist = new Wishlist($data);
        $wishlist->setAttribute('user_id', $userId);
        $wishlist->save();

        return $wishlist;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateWishlist(Wishlist $wishlist, array $data): Wishlist
    {
        $wishlist->update($data);

        return $wishlist->refresh();
    }

    public function deleteWishlist(Wishlist $wishlist): bool
    {
        return (bool) $wishlist->delete();
    }

    public function findOrCreateWishlistSavingsGoal(string $userId): SavingsGoal
    {
        $savingsGoal = SavingsGoal::where('name', 'Wishlist')
            ->where('user_id', $userId)
            ->first();

        if (! $savingsGoal) {
            $savingsGoal = new SavingsGoal([
                'name' => 'Wishlist',
                'target_amount' => 0,
                'current_amount' => 0,
                'status' => 'active',
            ]);

            $savingsGoal->setAttribute('user_id', $userId);
            $savingsGoal->save();
        }

        return $savingsGoal;
    }

    public function deductSavingsGoalAmount(string $savingsGoalId, string $userId, float $amount): void
    {
        $savingsGoal = SavingsGoal::where('id', $savingsGoalId)
            ->where('user_id', $userId)
            ->lockForUpdate()
            ->first();

        if ($savingsGoal) {
            $savingsGoal->current_amount = max(
                0.0,
                (float) $savingsGoal->current_amount - $amount
            );

            $savingsGoal->save();
        }
    }

    public function deleteExpiredArchivedWishlists(Carbon $cutoffDate, int $chunkSize = 200): int
    {
        $deleted = 0;

        Wishlist::where('status', 'archived')
            ->whereNotNull('archived_at')
            ->where('archived_at', '<=', $cutoffDate)
            ->chunkById($chunkSize, function ($wishlists) use (&$deleted) {
                foreach ($wishlists as $wishlist) {
                    if ($wishlist->delete()) {
                        $deleted++;
                    }
                }
            });

        return $deleted;
    }

    /**
     * Iterasi wishlist berstatus delayed yang masa tundanya sudah habis.
     */
    public function chunkDelayEnded(string $date, int $size, callable $callback): bool
    {
        return $this->model->query()
            ->where('status', 'delayed')
            ->whereNotNull('delay_until')
            ->where('delay_until', '<=', $date)
            ->with('user')
            ->chunkById($size, $callback);
    }

    /**
     * Klaim atomik: hanya satu proses yang berhasil mengubah status.
     */
    public function claimPendingDecision(string $id): bool
    {
        return $this->model->query()
            ->whereKey($id)
            ->where('status', 'delayed')
            ->update(['status' => 'pending_decision']) > 0;
    }
}
