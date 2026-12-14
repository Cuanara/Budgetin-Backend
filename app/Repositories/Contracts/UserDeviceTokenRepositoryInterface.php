<?php

namespace App\Repositories\Contracts;

use App\Models\UserDeviceToken;
use Illuminate\Support\Collection;

/**
 * @extends BaseRepositoryInterface<UserDeviceToken>
 */
interface UserDeviceTokenRepositoryInterface extends BaseRepositoryInterface
{
    public function deleteByToken(string $token): int;
    public function registerOrUpdate(array $data): UserDeviceToken;
    public function getByUserId(string $userId): Collection;
}
