<?php

namespace App\Services;

use App\Exceptions\AuthException;
use App\Helpers\AuthContextHelper;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Repositories\Contracts\UserDeviceTokenRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * @extends BaseService<User>
 */
class UserService extends BaseService
{
    private const AVATAR_DIR = 'avatars';

    private const AVATAR_DISK = 'public';

    /** @var array<int, string> */
    private const ALLOWED_PROFILE_FIELDS = [
        'name',
        'occupation',
        'phone_number',
        'avatar',
    ];

    public function __construct(
        protected UserRepositoryInterface $userRepository,
        private readonly UserDeviceTokenRepositoryInterface $userDeviceTokenRepository,
    ) {
        parent::__construct($userRepository);
    }

    /**
     * Menyimpan atau memperbarui token perangkat pengguna.
     *
     * @param  array<string, mixed>  $data
     */
    public function registerDeviceToken(array $data): UserDeviceToken
    {
        return $this->userDeviceTokenRepository->registerOrUpdate($data);
    }

    /**
     * Memperbarui profil pengguna tanpa mengubah email maupun mengganggu sesi autentikasi.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthException
     */
    public function updateProfile(string $id, array $data): User
    {
        $this->ensureOwnAccount($id);

        $filteredData = array_intersect_key($data, array_flip(self::ALLOWED_PROFILE_FIELDS));
        $user = $this->userRepository->findOrFail($id);
        $oldAvatar = $user->avatar;
        $newAvatarPath = null;

        if (array_key_exists('avatar', $filteredData)) {
            $avatar = $filteredData['avatar'];
            unset($filteredData['avatar']);

            if ($avatar instanceof UploadedFile) {
                $storedPath = $avatar->store(
                    self::AVATAR_DIR,
                    self::AVATAR_DISK
                );

                if (is_string($storedPath)) {
                    $newAvatarPath = $storedPath;
                    $filteredData['avatar'] = $newAvatarPath;
                }
            } elseif ($avatar === null) {
                $filteredData['avatar'] = null;
            }
        }

        if ($filteredData === []) {
            return $user;
        }

        try {
            $updatedUser = $this->userRepository->update($id, $filteredData);
        } catch (Throwable $e) {
            if ($newAvatarPath !== null) {
                Storage::disk(self::AVATAR_DISK)->delete($newAvatarPath);
            }

            throw $e;
        }

        if (
            array_key_exists('avatar', $filteredData)
            && $oldAvatar
            && $oldAvatar !== $updatedUser->avatar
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
     * Mengubah password pengguna tanpa memutus sesi autentikasi perangkat saat ini.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthException
     */
    public function changePassword(string $id, array $data): void
    {
        $this->ensureOwnAccount($id);

        $user = $this->userRepository->findOrFail($id);

        if (! $user->password) {
            throw new AuthException('Akun Google belum memiliki password lokal.', 422);
        }

        $currentPassword = is_string($data['current_password'] ?? null) ? $data['current_password'] : '';
        if (! Hash::check($currentPassword, $user->password)) {
            throw new AuthException('Password lama tidak sesuai', 422);
        }

        $this->userRepository->update($id, [
            'password' => $data['password'],
        ]);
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
}
