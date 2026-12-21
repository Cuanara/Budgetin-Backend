<?php

namespace App\Repositories;

use App\Models\UserDeviceToken;
use App\Repositories\Contracts\UserDeviceTokenRepositoryInterface;
use Illuminate\Support\Collection;
/**
 * @extends BaseRepository<UserDeviceToken>
 */
class UserDeviceTokenRepository extends BaseRepository implements UserDeviceTokenRepositoryInterface
{
    protected function model(): string
    {
        return UserDeviceToken::class;
    }

    public function deleteByToken(string $token): int
    {
        return $this->model->query()
            ->where('token', $token)
            ->delete();
    }
    /**
     * Mendaftarkan token baru atau memperbarui token yang sudah ada.
     *
     * @param array<string, mixed> $data
     */
    public function registerOrUpdate(array $data): UserDeviceToken
    {
        $deviceToken = UserDeviceToken::withTrashed()
            ->firstOrNew(['token' => $data['token']]);

        $deviceToken->fill([
            'user_id' => $data['user_id'],
            'platform' => $data['platform'],
        ]);

        if ($deviceToken->exists && $deviceToken->trashed()) {
            $deviceToken->restore();
        } else {
            $deviceToken->save();
        }

        return $deviceToken;
    }
    public function getByUserId( string $userId): Collection
    {
        return $this->model->query()
            ->where('user_id', $userId)
            ->get();
    }
}
