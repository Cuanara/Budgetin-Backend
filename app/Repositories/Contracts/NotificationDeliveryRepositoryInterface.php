<?php

namespace App\Repositories;

use App\Models\NotificationDelivery;
use App\Repositories\Contracts\NotificationDeliveryRepositoryInterface;

/**
 * @extends BaseRepository<NotificationDelivery>
 */
class NotificationDeliveryRepository extends BaseRepository implements NotificationDeliveryRepositoryInterface
{
    protected function model(): string
    {
        return NotificationDelivery::class;
    }

    public function firstOrCreateForNotification(
        string $notificationId,
        string $deviceToken,
        array $data,
    ): NotificationDelivery {
        return NotificationDelivery::query()->firstOrCreate(
            [
                'notification_id' => $notificationId,
                'user_device_token_id' => $deviceToken,
            ],
            $data,
        );
    }

    public function findWithDeviceToken(
        string $id,
    ): ?NotificationDelivery {
        return NotificationDelivery::query()
            ->with('deviceToken')
            ->find($id);
    }

    public function lockById(
        string $id,
    ): NotificationDelivery {
        return NotificationDelivery::query()
            ->lockForUpdate()
            ->findOrFail($id);
    }
}
