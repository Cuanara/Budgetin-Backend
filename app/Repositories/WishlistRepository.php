<?php

namespace App\Repositories;

use App\Models\SavingsGoal;
use App\Models\Wishlist;
use App\Repositories\Contracts\WishlistRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends BaseRepository<Wishlist>
 */
class WishlistRepository extends BaseRepository implements WishlistRepositoryInterface
{
    protected function model(): string
    {
        return Wishlist::class;
    }

    public function syncExpiredWishlistsForUser(string $userId): void
    {
        $today = Carbon::today();

        $expiredWishlists = Wishlist::where('user_id', $userId)
            ->where('status', 'delayed')
            ->whereNotNull('delay_until')
            ->whereDate('delay_until', '<=', $today)
            ->get();

        foreach ($expiredWishlists as $wishlist) {
            if ((float) $wishlist->saved_amount >= (float) $wishlist->price) {
                $wishlist->status = 'pending_decision';
            } else {
                $wishlist->status = 'archived';
                $wishlist->paused_remaining_days = null;
                $wishlist->archived_at = Carbon::now('Asia/Jakarta');
            }
            $wishlist->save();
        }
    }

    /**
     * @return Collection<int, Wishlist>
     */
    public function getAllByUser(string $userId, ?string $tab = null, ?string $sort = null, ?string $category = null): Collection
    {
        $query = Wishlist::where('user_id', $userId);

        if ($tab === 'active') {
            $query->whereIn('status', ['delayed', 'pending_decision']);
        } elseif ($tab === 'archived') {
            $query->where('status', 'archived');
        } elseif ($tab === 'bought') {
            $query->where('status', 'bought');
        }

        if ($category !== null) {
            $query->where('category', $category);
        }

        match ($sort) {
            'oldest' => $query->orderBy('created_at', 'asc'),
            'price_asc' => $query->orderBy('price', 'asc'),
            'price_desc' => $query->orderBy('price', 'desc'),
            'delay_asc' => $query->orderByRaw('CASE WHEN delay_until IS NULL THEN 1 ELSE 0 END, delay_until ASC'),
            'delay_desc' => $query->orderByRaw('CASE WHEN delay_until IS NULL THEN 1 ELSE 0 END, delay_until DESC'),
            'progress_desc' => $query->orderByRaw('CASE WHEN price > 0 THEN (saved_amount / price) ELSE 0 END DESC'),
            default => $query->orderBy('created_at', 'desc'),
        };

        return $query->get();
    }

    public function getTotalSavedAmountByUser(string $userId): float
    {
        return (float) Wishlist::where('user_id', $userId)
            ->whereIn('status', ['delayed', 'pending_decision', 'archived'])
            ->sum('saved_amount');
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
        return Wishlist::create($data);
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
            ->where(function ($q) use ($userId) {
                $q->whereHas('wishlists', fn ($wq) => $wq->where('user_id', $userId))
                    ->orWhereHas('deposits.wallet', fn ($dq) => $dq->where('user_id', $userId));
            })
            ->first();

        if (! $savingsGoal) {
            $savingsGoal = SavingsGoal::create([
                'name' => 'Wishlist',
                'target_amount' => 0,
                'current_amount' => 0,
                'status' => 'active',
            ]);
        }

        return $savingsGoal;
    }

    public function deductSavingsGoalAmount(string $savingsGoalId, string $userId, float $amount): void
    {
        $savingsGoal = SavingsGoal::where('id', $savingsGoalId)
            ->where(function ($q) use ($userId) {
                $q->whereHas('wishlists', fn ($wq) => $wq->where('user_id', $userId))
                    ->orWhereHas('deposits.wallet', fn ($dq) => $dq->where('user_id', $userId));
            })
            ->lockForUpdate()
            ->first();

        if ($savingsGoal) {
            $savingsGoal->current_amount = max(0.0, (float) $savingsGoal->current_amount - $amount);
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
