<?php

namespace App\Services;

use App\Models\Wishlist;
use App\Notifications\WishlistDelayEnded;
use App\Repositories\Contracts\WishlistRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WishlistService
{
    public function __construct(
        private readonly WishlistRepositoryInterface $wishlistRepository,
    ) {}

    /**
     * @return array<string, mixed>
     */
    private function buildArchivePayload(?int $pausedRemainingDays, bool $keepCurrentArchivedAt = false, ?Wishlist $existing = null): array
    {
        $archivedAt = ($keepCurrentArchivedAt && $existing?->archived_at !== null)
            ? $existing->archived_at
            : Carbon::now('Asia/Jakarta');

        return [
            'status' => 'archived',
            'paused_remaining_days' => $pausedRemainingDays !== null ? max(0, $pausedRemainingDays) : null,
            'archived_at' => $archivedAt,
        ];
    }

    public function notifyEndedDelays(): int
    {
        $today = now('Asia/Jakarta')->toDateString();
        $sent = 0;

        $this->wishlistRepository->chunkDelayEnded($today, 200, function ($wishlists) use (&$sent) {
            foreach ($wishlists as $wishlist) {
                $claimed = $this->wishlistRepository->claimPendingDecision($wishlist->id);

                if (! $claimed || ! $wishlist->user) {
                    continue;
                }

                $wishlist->status = 'pending_decision';
                $wishlist->user->notify(new WishlistDelayEnded($wishlist));
                $sent++;
            }
        });

        return $sent;
    }

    /**
     * @return array{items: Collection<int, Wishlist>, total_wishlist_savings: float}
     */
    public function getAll(?string $tab = null, ?string $sort = null, ?string $category = null): array
    {
        $userId = (string) Auth::guard('api')->id();

        $this->wishlistRepository->syncExpiredWishlistsForUser($userId);

        $wishlists = $this->wishlistRepository->getAllByUser($userId, $tab, $sort, $category);
        $totalWishlistSavings = $this->wishlistRepository->getTotalSavedAmountByUser($userId);

        return [
            'items' => $wishlists,
            'total_wishlist_savings' => $totalWishlistSavings,
        ];
    }

    public function getById(string $id): Wishlist
    {
        $userId = (string) Auth::guard('api')->id();

        $this->wishlistRepository->syncExpiredWishlistsForUser($userId);

        return $this->wishlistRepository->findByUser($id, $userId);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Wishlist
    {
        return DB::transaction(function () use ($data) {
            $userId = (string) Auth::guard('api')->id();
            $delayDays = (int) ($data['delay_days'] ?? 7);

            if (empty($data['savings_goal_id'])) {
                $wishlistGoal = $this->wishlistRepository->findOrCreateWishlistSavingsGoal($userId);
                $data['savings_goal_id'] = $wishlistGoal->id;
            }

            if (! isset($data['price']) && isset($data['target_budget'])) {
                $data['price'] = $data['target_budget'];
            }
            unset($data['target_budget']);

            $data['user_id'] = $userId;
            $data['saved_amount'] = 0;
            $data['delay_days'] = $delayDays;
            $data['delay_until'] = Carbon::today('Asia/Jakarta')->addDays($delayDays)->toDateString();
            $data['archived_at'] = null;
            $data['status'] = 'delayed';

            return $this->wishlistRepository->create($data);
        });
    }

    public function delete(string $id): bool
    {
        return DB::transaction(function () use ($id) {
            $userId = (string) Auth::guard('api')->id();
            $wishlist = $this->wishlistRepository->findByUserForUpdate($id, $userId);

            return $this->wishlistRepository->deleteWishlist($wishlist);
        });
    }

    public function archive(string $id): Wishlist
    {
        return DB::transaction(function () use ($id) {
            $userId = (string) Auth::guard('api')->id();
            $wishlist = $this->wishlistRepository->findByUserForUpdate($id, $userId);

            if (in_array($wishlist->status, ['bought', 'cancelled'], true)) {
                throw ValidationException::withMessages([
                    'wishlist' => 'Wishlist yang sudah dibeli atau dibatalkan tidak dapat diarsipkan.',
                ]);
            }

            if ($wishlist->status === 'archived') {
                if ($wishlist->archived_at === null) {
                    return $this->wishlistRepository->updateWishlist(
                        $wishlist,
                        $this->buildArchivePayload($wishlist->paused_remaining_days, true, $wishlist)
                    );
                }

                return $wishlist;
            }

            $remainingDays = max(
                0,
                (int) Carbon::today('Asia/Jakarta')->diffInDays(
                    Carbon::parse($wishlist->delay_until)->startOfDay(),
                    false
                )
            );

            return $this->wishlistRepository->updateWishlist(
                $wishlist,
                $this->buildArchivePayload($remainingDays)
            );
        });
    }

    public function unarchive(string $id, ?int $delayDays = null): Wishlist
    {
        return DB::transaction(function () use ($id, $delayDays) {
            $userId = (string) Auth::guard('api')->id();
            $wishlist = $this->wishlistRepository->findByUserForUpdate($id, $userId);

            if ($wishlist->status !== 'archived') {
                throw ValidationException::withMessages([
                    'wishlist' => 'Hanya wishlist yang diarsipkan yang dapat diaktifkan kembali.',
                ]);
            }

            if ($delayDays !== null) {
                $days = max(1, $delayDays);
            } elseif ($wishlist->paused_remaining_days !== null && $wishlist->paused_remaining_days > 0) {
                // Diarsipkan manual oleh pengguna: lanjutkan sisa waktunya
                $days = (int) $wishlist->paused_remaining_days;
            } else {
                // Masuk arsip karena masa tunda habis & saldo kurang: ulangi sesuai waktu awal
                $days = max(1, (int) ($wishlist->delay_days ?? 7));
            }

            return $this->wishlistRepository->updateWishlist($wishlist, [
                'status' => 'delayed',
                'paused_remaining_days' => null,
                'delay_until' => Carbon::today('Asia/Jakarta')->addDays($days)->toDateString(),
                'archived_at' => null,
            ]);
        });
    }

    public function confirmPurchase(string $id, bool $purchased): Wishlist
    {
        return DB::transaction(function () use ($id, $purchased) {
            $userId = (string) Auth::guard('api')->id();
            $this->wishlistRepository->syncExpiredWishlistsForUser($userId);

            $wishlist = $this->wishlistRepository->findByUserForUpdate($id, $userId);

            if ($wishlist->status !== 'pending_decision') {
                throw ValidationException::withMessages([
                    'wishlist' => 'Wishlist belum siap untuk keputusan pembelian. Pastikan masa tunda telah selesai dan saldo mencukupi.',
                ]);
            }

            if ($purchased) {
                if ((float) $wishlist->saved_amount < (float) $wishlist->price) {
                    throw ValidationException::withMessages([
                        'saved_amount' => 'Saldo tabungan wishlist tidak mencukupi untuk membeli barang ini.',
                    ]);
                }

                $remainingBalance = max(0.0, (float) $wishlist->saved_amount - (float) $wishlist->price);

                if ($wishlist->savings_goal_id) {
                    $this->wishlistRepository->deductSavingsGoalAmount(
                        (string) $wishlist->savings_goal_id,
                        $userId,
                        (float) $wishlist->price
                    );
                }

                return $this->wishlistRepository->updateWishlist($wishlist, [
                    'saved_amount' => $remainingBalance,
                    'status' => 'bought',
                    'archived_at' => null,
                ]);
            }

            return $this->wishlistRepository->updateWishlist(
                $wishlist,
                $this->buildArchivePayload(null)
            );
        });
    }

    public function pruneExpiredArchived(int $days = 30, int $chunkSize = 200): int
    {
        $cutoffDate = Carbon::now('Asia/Jakarta')->subDays($days);

        return $this->wishlistRepository->deleteExpiredArchivedWishlists($cutoffDate, $chunkSize);
    }
}
