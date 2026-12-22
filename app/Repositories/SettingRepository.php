<?php

namespace App\Repositories;

use App\Models\Setting;
use App\Repositories\Contracts\SettingRepositoryInterface;

class SettingRepository extends BaseRepository implements SettingRepositoryInterface
{
    protected function model(): string
    {
        return Setting::class;
    }

    public function findByUserWithTrashed(string $userId): ?Setting
    {
        return Setting::withTrashed()->where('user_id', $userId)->first();
    }

    public function restoreWithData(Setting $setting, array $data): Setting
    {
        $setting->restore();
        $setting->update($data);

        return $setting->refresh();
    }
    public function findByUser(string $userId): ?Setting
    {
        return Setting::where('user_id', $userId)->first();
    }
}