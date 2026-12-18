<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AuthException;
use App\Helpers\AuthContextHelper;
use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePassword\ChangePasswordRequest;
use App\Http\Requests\TokenDeviceRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use OpenApi\Attributes as OA;

class UserController extends Controller
{
    public function __construct(
        private UserService $userService
    ) {}

    #[OA\Put(
        path: '/api/users/{id}',
        summary: 'Memperbarui data profil pengguna',
        description: 'Memperbarui nama (maksimal 30 karakter) dan informasi profil pengguna yang sedang login. Email tidak dapat diubah dan sesi autentikasi tetap aktif.',
        security: [['bearerAuth' => []]],
        tags: ['User Profile'],
        parameters: [
            new OA\Parameter(
                name: 'id',
                in: 'path',
                required: true,
                description: 'UUID user yang sedang login',
                schema: new OA\Schema(type: 'string', format: 'uuid')
            ),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 30, example: 'Nadia Putri'),
                    new OA\Property(property: 'occupation', type: 'string', nullable: true, maxLength: 255, example: 'Mahasiswa'),
                    new OA\Property(property: 'phone_number', type: 'string', nullable: true, maxLength: 20, example: '081234567890'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Berhasil memperbarui profil pengguna'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Akun tidak sesuai dengan yang login'),
            new OA\Response(response: 422, description: 'Validasi gagal (termasuk jika mencoba mengubah email atau nama > 30 karakter)'),
            new OA\Response(response: 500, description: 'Terjadi kesalahan pada server'),
        ]
    )]
    #[OA\Patch(
        path: '/api/users/{id}',
        summary: 'Memperbarui sebagian data profil pengguna',
        description: 'Memperbarui nama (maksimal 30 karakter) atau foto profil pengguna yang sedang login. Email tidak dapat diubah dan sesi autentikasi tetap aktif.',
        security: [['bearerAuth' => []]],
        tags: ['User Profile'],
        parameters: [
            new OA\Parameter(
                name: 'id',
                in: 'path',
                required: true,
                description: 'UUID user yang sedang login',
                schema: new OA\Schema(type: 'string', format: 'uuid')
            ),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 30, example: 'Nadia Putri'),
                    new OA\Property(property: 'occupation', type: 'string', nullable: true, maxLength: 255, example: 'Mahasiswa'),
                    new OA\Property(property: 'phone_number', type: 'string', nullable: true, maxLength: 20, example: '081234567890'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Berhasil memperbarui profil pengguna'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Akun tidak sesuai dengan yang login'),
            new OA\Response(response: 422, description: 'Validasi gagal'),
            new OA\Response(response: 500, description: 'Terjadi kesalahan pada server'),
        ]
    )]
    public function update(UpdateUserRequest $request, string $id): JsonResponse
    {
        try {
            $user = $this->userService->updateProfile(
                $id,
                $request->validated()
            );

            return ResponseHelper::success(
                new UserResource($user),
                'Berhasil memperbarui profil pengguna'
            );
        } catch (\Throwable $e) {
            Log::error('Error saat memperbarui profil pengguna: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return ResponseHelper::error(
                $e instanceof AuthException
                    ? $e->getMessage()
                    : 'Terjadi kesalahan pada server',
                $e instanceof AuthException
                    ? $e->getStatusCode()
                    : 500
            );
        }
    }


    #[OA\Delete(
        path: '/api/users/avatar',   
        summary: 'Menghapus avatar profil user',
        description: 'Menghapus avatar profil user yang sedang login dan mengosongkan data avatar di database.',
        security: [['bearerAuth' => []]],
        tags: ['User'],
        parameters: [
            new OA\Parameter(
                name: 'id',
                in: 'path',
                required: true,
                description: 'ID user pemilik avatar',
                schema: new OA\Schema(
                    type: 'string',
                    example: '01a1fdd4-b997-73bf-b43b-5cafcd4279df'
                )
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Avatar berhasil dihapus',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'success'),
                        new OA\Property(property: 'message', type: 'string', example: 'Avatar profil berhasil dihapus.'),
                        new OA\Property(property: 'data', type: 'object'),
                    ]
                )
            ),
            new OA\Response(
                response: 401,
                description: 'Belum login atau token tidak valid'
            ),
            new OA\Response(
                response: 403,
                description: 'Akun tidak sesuai dengan yang login'
            ),
            new OA\Response(
                response: 500,
                description: 'Terjadi kesalahan pada server'
            ),
        ]
    )]

    public function deleteAvatar(): JsonResponse
    {
        try {
            $userId = (string) AuthContextHelper::userLogin()->id();

            $user = $this->userService->deleteAvatar($userId);

            return ResponseHelper::success(
                new UserResource($user),
                'Avatar profil berhasil dihapus.'
            );
        } catch (AuthException $e) {
            return ResponseHelper::error(
                $e->getMessage(),
                $e->getCode()
            );
        } catch (\Throwable $e) {
            Log::error('Error saat menghapus avatar profil: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return ResponseHelper::error(
                'Terjadi kesalahan pada server',
                500
            );
        }
    }


    #[OA\Delete(
        path: '/api/users/{id}',
        summary: 'Menghapus user',
        description: 'Menghapus user berdasarkan ID.',
        security: [['bearerAuth' => []]],
        tags: ['User'],
        parameters: [
            new OA\Parameter(
                name: 'id',
                in: 'path',
                required: true,
                description: 'ID user yang akan dihapus',
                schema: new OA\Schema(type: 'string', example: '01a1fdd4-b997-73bf-b43b-5cafcd4279df')
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Berhasil menghapus user',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'success'),
                        new OA\Property(property: 'message', type: 'string', example: 'Berhasil menghapus user'),
                        new OA\Property(property: 'data', type: 'object', nullable: true, example: null),
                    ]
                )
            ),
            new OA\Response(
                response: 401,
                description: 'Belum login / token tidak valid',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'error'),
                        new OA\Property(property: 'message', type: 'string', example: 'Sesi berakhir, silakan login kembali'),
                    ]
                )
            ),
            new OA\Response(
                response: 403,
                description: 'Akun tidak sesuai dengan yang login',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'error'),
                        new OA\Property(property: 'message', type: 'string', example: 'Akun tidak sesuai dengan yang login'),
                    ]
                )
            ),
            new OA\Response(
                response: 500,
                description: 'Terjadi kesalahan pada server',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'error'),
                        new OA\Property(property: 'message', type: 'string', example: 'Terjadi kesalahan pada server'),
                    ]
                )
            ),
        ]
    )]
    public function destroy(string $id): JsonResponse
    {
        try {
            $result = $this->userService->delete($id);

            if (! $result) {
                return ResponseHelper::error('Akun telah terhapus atau belum terdaftar', 401);
            }

            return ResponseHelper::success(null, 'Berhasil menghapus user');
        } catch (AuthException $e) {
            return ResponseHelper::error(
                $e->getMessage(),
                $e->getCode(),
            );
        } catch (\Throwable $e) {
            Log::error('Error saat menghapus user: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return ResponseHelper::error('Terjadi kesalahan pada server', 500);
        }
    }

    #[OA\Post(
        path: '/api/users/token-device',
        summary: 'Menambahkan token device user',
        description: 'Menyimpan token device (FCM) milik user yang sedang login.',
        security: [['bearerAuth' => []]],
        tags: ['User'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['token', 'platform'],
                properties: [
                    new OA\Property(property: 'token', type: 'string', maxLength: 512, example: 'fcm_token_abc123...'),
                    new OA\Property(property: 'platform', type: 'string', enum: ['web', 'android', 'ios'], example: 'android'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Berhasil menambahkan token device',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'success'),
                        new OA\Property(property: 'message', type: 'string', example: 'Berhasil menambahkan token device'),
                        new OA\Property(property: 'data', type: 'object', nullable: true, example: null),
                    ]
                )
            ),
            new OA\Response(
                response: 401,
                description: 'Belum login / token tidak valid',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'error'),
                        new OA\Property(property: 'message', type: 'string', example: 'Sesi berakhir, silakan login kembali'),
                    ]
                )
            ),
            new OA\Response(
                response: 500,
                description: 'Terjadi kesalahan pada server',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'error'),
                        new OA\Property(property: 'message', type: 'string', example: 'Terjadi kesalahan pada server'),
                    ]
                )
            ),
        ]
    )]
    public function addTokenDevice(TokenDeviceRequest $request): JsonResponse
    {
        try {
            $this->userService->registerDeviceToken($request->validated());

            return ResponseHelper::success(null, 'Berhasil menambahkan token device');
        } catch (\Throwable $e) {
            Log::error('Error saat memasukkan token device: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return ResponseHelper::error('Terjadi kesalahan pada server', 500);
        }
    }

    #[OA\Put(
        path: '/api/change-password',
        summary: 'Mengubah password pengguna',
        description: 'Mengubah password akun pengguna yang sedang login dengan memverifikasi password lama terlebih dahulu.',
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['current_password', 'password', 'password_confirmation'],
                properties: [
                    new OA\Property(
                        property: 'current_password',
                        type: 'string',
                        example: 'PasswordLama123'
                    ),
                    new OA\Property(
                        property: 'password',
                        type: 'string',
                        minLength: 8,
                        example: 'PasswordBaru123'
                    ),
                    new OA\Property(
                        property: 'password_confirmation',
                        type: 'string',
                        example: 'PasswordBaru123'
                    ),
                ]
            )
        ),
        tags: ['User Profile'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Password berhasil diperbarui',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: 'status',
                            type: 'string',
                            example: 'success'
                        ),
                        new OA\Property(
                            property: 'message',
                            type: 'string',
                            example: 'Password berhasil diperbarui'
                        ),
                        new OA\Property(
                            property: 'data',
                            type: 'object',
                            nullable: true,
                            example: null
                        ),
                    ]
                )
            ),
            new OA\Response(
                response: 401,
                description: 'Unauthenticated'
            ),
            new OA\Response(
                response: 422,
                description: 'Validasi gagal atau password lama tidak sesuai'
            ),
            new OA\Response(
                response: 429,
                description: 'Terlalu banyak permintaan ganti password'
            ),
            new OA\Response(
                response: 500,
                description: 'Terjadi kesalahan pada server'
            ),
        ]
    )]
    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        try {
            $userId = (string) AuthContextHelper::userLogin()->id();

            $this->userService->changePassword(
                $userId,
                $request->validated()
            );

            return ResponseHelper::success(
                null,
                'Password berhasil diperbarui'
            );
        } catch (\Throwable $e) {
            Log::error('Gagal mengubah password pengguna: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return ResponseHelper::error(
                $e instanceof AuthException
                    ? $e->getMessage()
                    : 'Terjadi kesalahan pada server',
                $e instanceof AuthException ? $e->getStatusCode() : 500
            );
        }
    }
}
