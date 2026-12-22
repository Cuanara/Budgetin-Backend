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
            'in_savings' => false,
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
     * @return array<string, mixed>
     */
    public function getAll(
        ?string $tab = null,
        ?string $sort = null,
        ?string $category = null,
        ?string $search = null,
        ?string $filter = null
    ): array {
        $userId = (string) Auth::guard('api')->id();

        $this->wishlistRepository->syncExpiredWishlistsForUser($userId);

        $wishlistWallet = $this->wishlistRepository->getOrCreateWishlistWallet($userId);
        $walletBalance = (float) $wishlistWallet->balance;

        $wishlists = $this->wishlistRepository->getAllByUser($userId, $tab, $sort, $category, $search, $filter);
        $this->attachWalletBalance($wishlists, $walletBalance);

        $metrics = $this->wishlistRepository->getSummaryMetricsByUser($userId);
        $remainingNeeded = max(0.0, $metrics['total_active_target'] - $walletBalance);

        return [
            'items' => $wishlists,
            'wishlist_wallet_id' => (string) $wishlistWallet->id,
            'total_wishlist_savings' => $walletBalance,
            'remaining_needed_for_all_wishlists' => $remainingNeeded,
            'total_archived_amount' => $metrics['total_archived_amount'],
            'active_count' => $metrics['active_count'],
            'archived_count' => $metrics['archived_count'],
            'expired_count' => $metrics['expired_count'],
        ];
    }

    public function getById(string $id): Wishlist
    {
        $userId = (string) Auth::guard('api')->id();

        $this->wishlistRepository->syncExpiredWishlistsForUser($userId);

        $wishlistWallet = $this->wishlistRepository->getOrCreateWishlistWallet($userId);
        $wishlist = $this->wishlistRepository->findByUser($id, $userId);
        $wishlist->setAttribute('wishlist_wallet_balance', (float) $wishlistWallet->balance);

        return $wishlist;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Wishlist
    {
        return DB::transaction(function () use ($data) {
            $userId = (string) Auth::guard('api')->id();
            $delayDays = (int) ($data['delay_days'] ?? 7);

            $wishlistWallet = $this->wishlistRepository->getOrCreateWishlistWallet($userId);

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
            $data['in_savings'] = false;
            $data['notify_when_sufficient'] = false;

            $wishlist = $this->wishlistRepository->create($data);
            $wishlist->setAttribute('wishlist_wallet_balance', (float) $wishlistWallet->balance);

            return $wishlist;
        });
    }

    public function update(string $id, array $data): Wishlist
    {
        return DB::transaction(function () use ($id, $data) {
            $userId = (string) Auth::guard('api')->id();
            $wallet = $this->wishlistRepository->getOrCreateWishlistWallet($userId);
            $wishlist = $this->wishlistRepository->findByUserForUpdate($id, $userId);

            if (in_array($wishlist->status, ['bought', 'cancelled'], true)) {
                throw ValidationException::withMessages([
                    'wishlist' => 'Wishlist yang sudah dibeli atau dibatalkan tidak dapat diubah.',
                ]);
            }

            $priceChanged = isset($data['price']) && (float) $data['price'] !== (float) $wishlist->price;

            if ($priceChanged) {
                $wishlist->sufficient_notified_at = null;
            }

            $updated = $this->wishlistRepository->updateWishlist($wishlist, $data);

            if ($priceChanged) {
                rescue(fn () => app(NotificationTriggerService::class)->checkWishlistBalance($userId));
            }

            $updated->setAttribute('wishlist_wallet_balance', (float) $wallet->balance);

            return $updated;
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
            $wishlistWallet = $this->wishlistRepository->getOrCreateWishlistWallet($userId);
            $wishlist = $this->wishlistRepository->findByUserForUpdate($id, $userId);

            if (in_array($wishlist->status, ['bought', 'cancelled'], true)) {
                throw ValidationException::withMessages([
                    'wishlist' => 'Wishlist yang sudah dibeli atau dibatalkan tidak dapat diarsipkan.',
                ]);
            }

            if ($wishlist->status === 'archived') {
                if ($wishlist->archived_at === null) {
                    $wishlist = $this->wishlistRepository->updateWishlist(
                        $wishlist,
                        $this->buildArchivePayload($wishlist->paused_remaining_days, true, $wishlist)
                    );
                }

                $wishlist->setAttribute('wishlist_wallet_balance', (float) $wishlistWallet->balance);

                return $wishlist;
            }

            $remainingDays = max(
                0,
                (int) Carbon::today('Asia/Jakarta')->diffInDays(
                    Carbon::parse($wishlist->delay_until)->startOfDay(),
                    false
                )
            );

            $updated = $this->wishlistRepository->updateWishlist(
                $wishlist,
                $this->buildArchivePayload($remainingDays)
            );
            $updated->setAttribute('wishlist_wallet_balance', (float) $wishlistWallet->balance);

            return $updated;
        });
    }

    public function unarchive(string $id, ?int $delayDays = null): Wishlist
    {
        return DB::transaction(function () use ($id, $delayDays) {
            $userId = (string) Auth::guard('api')->id();
            $wishlistWallet = $this->wishlistRepository->getOrCreateWishlistWallet($userId);
            $wishlist = $this->wishlistRepository->findByUserForUpdate($id, $userId);

            if ($wishlist->status !== 'archived') {
                throw ValidationException::withMessages([
                    'wishlist' => 'Hanya wishlist yang diarsipkan yang dapat diaktifkan kembali.',
                ]);
            }

            if ($delayDays !== null) {
                $days = max(7, $delayDays);
            } elseif ($wishlist->paused_remaining_days !== null && $wishlist->paused_remaining_days > 0) {
                // Diarsipkan manual oleh pengguna: lanjutkan sisa waktunya
                $days = (int) $wishlist->paused_remaining_days;
            } else {
                // Masuk arsip setelah masa tunda habis: ulangi sesuai waktu awal (min 7 hari)
                $days = max(7, (int) ($wishlist->delay_days ?? 7));
            }

            $updated = $this->wishlistRepository->updateWishlist($wishlist, [
                'status' => 'delayed',
                'paused_remaining_days' => null,
                'delay_until' => Carbon::today('Asia/Jakarta')->addDays($days)->toDateString(),
                'archived_at' => null,
            ]);
            $updated->setAttribute('wishlist_wallet_balance', (float) $wishlistWallet->balance);

            return $updated;
        });
    }

    /**
     * Memasukkan wishlist (yang masa tundanya selesai namun saldo belum cukup)
     * ke dropdown Wishlist pada halaman Tabungan sambil tetap tampil di halaman Wishlist.
     */
    public function moveToSavings(string $id, bool $notifyWhenSufficient = false): Wishlist
    {
        return DB::transaction(function () use ($id, $notifyWhenSufficient) {
            $userId = (string) Auth::guard('api')->id();
            $this->wishlistRepository->syncExpiredWishlistsForUser($userId);

            $wishlistWallet = $this->wishlistRepository->getOrCreateWishlistWallet($userId);
            $wishlist = $this->wishlistRepository->findByUserForUpdate($id, $userId);

            if (in_array($wishlist->status, ['bought', 'cancelled', 'archived'], true)) {
                throw ValidationException::withMessages([
                    'wishlist' => 'Wishlist yang sudah dibeli, dibatalkan, atau diarsipkan tidak dapat dimasukkan ke tabungan.',
                ]);
            }

            $savingsGoalId = $wishlist->savings_goal_id;
            if (empty($savingsGoalId)) {
                $wishlistGoal = $this->wishlistRepository->findOrCreateWishlistSavingsGoal($userId);
                $savingsGoalId = $wishlistGoal->id;
            }

            $updated = $this->wishlistRepository->updateWishlist($wishlist, [
                'savings_goal_id' => $savingsGoalId,
                'in_savings' => true,
                'notify_when_sufficient' => $notifyWhenSufficient,
            ]);

            rescue(fn () => app(NotificationTriggerService::class)->checkWishlistBalance($userId));
            $updated->setAttribute('wishlist_wallet_balance', (float) $wishlistWallet->balance);

            return $updated;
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
                    'wishlist' => 'Wishlist belum siap untuk keputusan pembelian. Pastikan masa tunda telah selesai.',
                ]);
            }

            if ($purchased) {
                $wishlistWallet = $this->wishlistRepository->getOrCreateWishlistWallet($userId, true);
                $walletBalance = (float) $wishlistWallet->balance;
                $price = (float) $wishlist->price;

                if ($walletBalance < $price) {
                    throw ValidationException::withMessages([
                        'wishlist_wallet_balance' => 'Saldo dompet wishlist tidak mencukupi untuk membeli barang ini.',
                    ]);
                }

                $updatedWallet = $this->wishlistRepository->deductWishlistWalletBalance($wishlistWallet, $price);

                if ($wishlist->savings_goal_id) {
                    $this->wishlistRepository->deductSavingsGoalAmount(
                        (string) $wishlist->savings_goal_id,
                        $userId,
                        $price
                    );
                }

                $updated = $this->wishlistRepository->updateWishlist($wishlist, [
                    'status' => 'bought',
                    'in_savings' => false,
                    'notify_when_sufficient' => false,
                    'archived_at' => null,
                ]);
                $updated->setAttribute('wishlist_wallet_balance', (float) $updatedWallet->balance);

                return $updated;
            }

            $wishlistWallet = $this->wishlistRepository->getOrCreateWishlistWallet($userId);
            $updated = $this->wishlistRepository->updateWishlist(
                $wishlist,
                $this->buildArchivePayload(null)
            );
            $updated->setAttribute('wishlist_wallet_balance', (float) $wishlistWallet->balance);

            return $updated;
        });
    }

    public function pruneExpiredArchived(int $days = 30, int $chunkSize = 200): int
    {
        $cutoffDate = Carbon::now('Asia/Jakarta')->subDays($days);

        return $this->wishlistRepository->deleteExpiredArchivedWishlists($cutoffDate, $chunkSize);
    }

    /**
     * @param  Collection<int, Wishlist>  $wishlists
     */
    private function attachWalletBalance(Collection $wishlists, float $walletBalance): void
    {
        foreach ($wishlists as $wishlist) {
            $wishlist->setAttribute('wishlist_wallet_balance', $walletBalance);
        }
    }
}
