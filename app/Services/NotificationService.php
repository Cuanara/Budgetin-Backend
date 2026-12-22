<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\User;
use App\Repositories\NotificationRepository;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/**
 * @extends BaseService<Notification>
 */
class NotificationService extends BaseService
{
    private const CATEGORIES = [
        'masa_tunda' => ['WishlistDelayEnded', 'WishlistDelayReminder'],
        'saldo' => ['BudgetAlmostDepleted', 'BudgetRolloverReminder', 'WishlistBalanceSufficient'],
        'transaksi' => ['TransactionSucceed'],
    ];

    public function __construct(
        protected NotificationRepository $notifRepository,
    ) {
        parent::__construct($notifRepository);
    }

    /**
     * Ambil daftar notifikasi milik user dengan pagination.
     *
     * @return LengthAwarePaginator<int, DatabaseNotification>
     */
    public function getUserNotifications(User $user, int $perPage = 10, ?string $category = null): LengthAwarePaginator
    {
        $perPage = max(1, min($perPage, 100));
        $query = $user->notifications();

        if ($category !== null) {
            $types = [];

            foreach (self::CATEGORIES[$category] as $name) {
                // cocokkan nama class maupun nama pendek di kolom type
                $types[] = "App\\Notifications\\{$name}";
                $types[] = Str::snake($name);
            }

            $query->whereIn('type', $types);
        }

        return $query->paginate($perPage)->withQueryString();
    }
    
    public function markAsRead(User $user, string $id): ?DatabaseNotification
    {
        $notification = $user->notifications()->find($id);

        if ($notification === null) {
            return null;
        }

        $notification->markAsRead();

        return $notification;
    }

    public function getUnreadCount(User $user): int
    {
        return $user->unreadNotifications()->count();
    }

    public function markAllAsRead(User $user): int
    {
        return $user->unreadNotifications()->update(['read_at' => now()]);
    }

    public function deleteForUser(User $user, string $id): bool
    {
        $notification = $user->notifications()->find($id);

        if ($notification === null) {
            return false;
        }

        return (bool) $notification->delete();
    }
}