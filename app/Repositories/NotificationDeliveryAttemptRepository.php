<?php

namespace App\Repositories;

use App\Models\NotificationDeliveryAttempt;
use App\Repositories\Contracts\NotificationDeliveryAttemptRepositoryInterface;

class NotificationDeliveryAttemptRepository extends BaseRepository implements NotificationDeliveryAttemptRepositoryInterface
{
    protected function model(): string
    {
        return NotificationDeliveryAttempt::class;
    }
}
