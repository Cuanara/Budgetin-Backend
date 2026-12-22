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
    public function __construct(
        protected SettingRepositoryInterface $settingRepository
    ) {
        parent::__construct($settingRepository);
    }

    /** Mengembalikan null kalau setting aktif sudah ada. */
    public function createForUser(User $user, array $data): ?Setting
    {
        $existing = $this->settingRepository->findByUserWithTrashed((string) $user->id);

        if (! $existing) {
            return $this->settingRepository->create($data + ['user_id' => $user->id]);
        }

        return $existing->trashed()
            ? $this->settingRepository->restoreWithData($existing, $data)
            : null;
    }

    public function updateNotifications(Setting $setting, array $data): Setting
    {
        $settings = $setting->settings ?? [];

        $settings['notifications'] = array_merge(
            $settings['notifications'] ?? [],
            $data['settings']['notifications']
        );

        return $this->settingRepository->update((string) $setting->id, ['settings' => $settings]);
    }
    public function getForUser(string $userId): ?Setting
    {
        return $this->settingRepository->findByUser($userId);
    }
}