<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use App\Repositories\Contracts\SettingRepositoryInterface;

/**
 * @extends BaseService<Setting>
 */
class SettingService extends BaseService
{
    public function __construct(SettingRepositoryInterface $settingRepository)
    {
        parent::__construct($settingRepository);
    }

    public function createForUser(User $user, array $data): Setting
    {
        $data['user_id'] = $user->id;

        return $this->repository->create($data);
    }

    public function updateNotifications(Setting $setting, array $data): Setting
    {
        $settings = $setting->settings ?? [];

        $settings['notifications'] = array_merge(
            $settings['notifications'] ?? [],
            $data['settings']['notifications']
        );

        return $this->repository->update((string) $setting->id, ['settings' => $settings]);
    }
}