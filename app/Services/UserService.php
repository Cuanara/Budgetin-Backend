<?php

namespace App\Services;

use App\Models\UserDeviceToken;
use App\Exceptions\AuthException;
use App\Helpers\AuthContextHelper;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Repositories\Contracts\UserDeviceTokenRepositoryInterface;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * @extends BaseService<User>
 */
class UserService extends BaseService
{
    private const AVATAR_DIR = 'avatars';

    private const AVATAR_DISK = 'public';

    public function __construct(
        protected UserRepositoryInterface $userRepository,
        private readonly UserDeviceTokenRepositoryInterface $userDeviceTokenRepository,
    ) {
        parent::__construct($userRepository);
    }
    /**
     * Menyimpan atau memperbarui token perangkat pengguna.
     *
     * @param array<string, mixed> $data
     */
    public function registerDeviceToken(array $data): UserDeviceToken
    {
        return $this->userDeviceTokenRepository->registerOrUpdate($data);
    }

    /**
     * Memperbarui profil pengguna.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthException
     */
    public function updateProfile(string $id, array $data): User
    {
        $this->ensureOwnAccount($id);

        $user = $this->userRepository->findOrFail($id);
        $oldAvatar = $user->avatar;
        $newAvatarPath = null;

        if (array_key_exists('avatar', $data)) {
            $avatar = $data['avatar'];
            unset($data['avatar']);

            if ($avatar instanceof UploadedFile) {
                $newAvatarPath = $avatar->store(
                    self::AVATAR_DIR,
                    self::AVATAR_DISK
                );

                $data['avatar'] = $newAvatarPath;
            } elseif ($avatar === null) {
                $data['avatar'] = null;
            }
        }

        try {
            $updatedUser = $this->userRepository->update($id, $data);
        } catch (Throwable $e) {
            if ($newAvatarPath !== null) {
                Storage::disk(self::AVATAR_DISK)->delete($newAvatarPath);
            }

            throw $e;
        }

        if (
            array_key_exists('avatar', $data) &&
            $oldAvatar &&
            $oldAvatar !== $updatedUser->avatar
        ) {
            Storage::disk(self::AVATAR_DISK)->delete($oldAvatar);
        }

        return $updatedUser;
    }

    /**
     * Menghapus avatar profil milik pengguna.
     *
     * @throws AuthException
     */
    public function deleteAvatar(string $id): User
    {
        $this->ensureOwnAccount($id);

        $user = $this->userRepository->findOrFail($id);
        $oldAvatar = $user->avatar;

        if ($oldAvatar === null) {
            return $user;
        }

        $updatedUser = $this->userRepository->clearAvatar($id);

        if (! filter_var($oldAvatar, FILTER_VALIDATE_URL)) {
            Storage::disk(self::AVATAR_DISK)->delete($oldAvatar);
        }

        return $updatedUser;
    }

    /**
     * Menghapus akun pengguna.
     *
     * @throws AuthException
     */
    public function delete(string $id): bool
    {
        $this->ensureOwnAccount($id);

        AuthContextHelper::userLogin()->logout();

        return $this->userRepository->delete($id);
    }

    /**
     * Memastikan pengguna hanya mengubah atau menghapus akunnya sendiri.
     *
     * @throws AuthException
     */
    private function ensureOwnAccount(string $id): void
    {
        if ((string) AuthContextHelper::userLogin()->id() !== $id) {
            throw new AuthException('Akun tidak sesuai dengan yang login', 403);
        }
    }

    public function changePassword(string $id, array $data): void
    {
        $this->ensureOwnAccount($id);

    $user = $this->userRepository->findOrFail($id);

    if (!$user->password || !Hash::check($data['current_password'], $user->password)) {
        throw new AuthException('Password lama tidak sesuai', 422);
    }

    $this->userRepository->update($id, [
        'password' => $data['password'],
    ]);
    }
}
