<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\User;
use App\Repositories\NotificationRepository;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * @extends BaseService<Notification>
 */
class NotificationService extends BaseService
{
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
    public function getUserNotifications(User $user, int $perPage = 10): LengthAwarePaginator
    {
        $perPage = max(1, min($perPage, 100));

        return $user->notifications()->paginate($perPage);
    }

    /**
     * Tandai satu notifikasi sebagai sudah dibaca.
     * Mengembalikan null jika notifikasi tidak ditemukan / bukan milik user.
     */
    public function markAsRead(User $user, string $id): ?DatabaseNotification
    {
        $notification = $user->notifications()->find($id);

        if ($notification === null) {
            return null;
        }

        $notification->markAsRead();

        return $notification;
    }

    /**
     * Hitung jumlah notifikasi yang belum dibaca.
     */
    public function getUnreadCount(User $user): int
    {
        return $user->unreadNotifications()->count();
    }

    /**
     * Tandai semua notifikasi user sebagai sudah dibaca.
     * Mengembalikan jumlah baris yang di-update.
     */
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
