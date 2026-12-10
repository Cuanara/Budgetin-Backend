<?php

namespace App\Repositories\Contracts;

use App\Models\NotificationDelivery;

/**
 * @extends BaseRepositoryInterface<NotificationDelivery>
 */
interface NotificationDeliveryRepositoryInterface extends BaseRepositoryInterface
{
    public function firstOrCreateForNotification(
        string $notificationId,
        string $deviceToken,
        array $data,
    ): NotificationDelivery;
}
