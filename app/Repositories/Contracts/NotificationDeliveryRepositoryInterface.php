<?php

namespace App\Repositories\Contracts;

use App\Models\NotificationDelivery;

interface NotificationDeliveryRepositoryInterface extends BaseRepositoryInterface
{
    public function firstOrCreateForNotification(
        string $notificationId,
        string $deviceTokenId,
        array $data,
    ): NotificationDelivery;

    public function findWithDeviceToken(
        string $id,
    ): ?NotificationDelivery;

    public function lockById(
        string $id,
    ): NotificationDelivery;
}