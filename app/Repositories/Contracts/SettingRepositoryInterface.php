<?php

namespace App\Repositories\Contracts;

use App\Models\Setting;

interface SettingRepositoryInterface extends BaseRepositoryInterface
{
    public function findByUserWithTrashed(string $userId): ?Setting;

    public function findByUser(string $userId): ?Setting;

    public function restoreWithData(Setting $setting, array $data): Setting;
}