<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AuthException;
use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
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

    /**
     * Update profil pengguna.
     */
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
                    ? $e->getCode()
                    : 500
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
            $this->userService->create($request->validated());

            return ResponseHelper::success(null, 'Berhasil menambahkan token device');
        } catch (\Throwable $e) {
            Log::error('Error saat memasukkan token device: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return ResponseHelper::error('Terjadi kesalahan pada server', 500);
        }
    }
}
