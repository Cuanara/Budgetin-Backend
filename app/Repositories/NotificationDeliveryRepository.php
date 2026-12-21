<?php

namespace App\Repositories;

use App\Models\NotificationDelivery;
use App\Repositories\Contracts\NotificationDeliveryRepositoryInterface;

class NotificationDeliveryRepository extends BaseRepository implements NotificationDeliveryRepositoryInterface
{
    protected function model(): string
    {
        return NotificationDelivery::class;
    }

    public function firstOrCreateForNotification(
        string $notificationId,
        string $deviceTokenId,
        array $data,
    ): NotificationDelivery {
        return $this->model->newQuery()->firstOrCreate(
            [
                'notification_id' => $notificationId,
                'user_device_token_id' => $deviceTokenId,
            ],
            $data,
        );
    }

    public function findWithDeviceToken(
        string $id,
    ): ?NotificationDelivery {
        return $this->model
            ->newQuery()
            ->with('deviceToken')
            ->find($id);
    }

    public function lockById(
        string $id,
    ): NotificationDelivery {
        return $this->model
            ->newQuery()
            ->lockForUpdate()
            ->findOrFail($id);
    }
}