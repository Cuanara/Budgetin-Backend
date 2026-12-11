<?php

namespace App\Repositories\Contracts;

use App\Models\UserDeviceToken;

/**
 * @extends BaseRepositoryInterface<UserDeviceToken>
 */
interface UserDeviceTokenRepositoryInterface extends BaseRepositoryInterface
{
    public function deleteByToken(string $token): int;
    public function registerOrUpdate(array $data): UserDeviceToken;
}
