<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Setting\StoreSettingRequest;
use App\Http\Requests\Setting\UpdateSettingRequest;
use App\Http\Resources\SettingResource;
use App\Models\Setting;
use App\Services\SettingService;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

class SettingController extends Controller
{
    public function __construct(
        private SettingService $settingService
    ) {}

    #[OA\Get(
        path: '/api/settings',
        summary: 'Ambil pengaturan milik user login',
        security: [['bearerAuth' => []]],
        tags: ['Settings'],
        responses: [
            new OA\Response(response: 200, description: 'Berhasil, data null kalau belum ada'),
            new OA\Response(response: 401, description: 'Unauthenticated', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function index(): JsonResponse
    {
        $setting = $this->settingService->getForUser((string) auth()->id());

        return ResponseHelper::success(
            $setting ? new SettingResource($setting) : null,
            'Pengaturan notifikasi berhasil diambil.'
        );
    }

    #[OA\Post(
        path: '/api/settings',
        summary: 'Buat pengaturan notifikasi',
        security: [['bearerAuth' => []]],
        tags: ['Settings'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(example: ['settings' => ['notifications' => ['wishlist_delay_ended' => true]]])
        ),
        responses: [
            new OA\Response(response: 201, description: 'Pengaturan berhasil dibuat'),
            new OA\Response(response: 401, description: 'Unauthenticated', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Pengaturan sudah ada', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Validasi gagal', content: new OA\JsonContent(ref: '#/components/schemas/ValidationErrorResponse')),
        ]
    )]
    public function store(StoreSettingRequest $request): JsonResponse
    {
        $setting = $this->settingService->createForUser($request->user(), $request->validated());

        if (! $setting) {
            return ResponseHelper::error('Pengaturan sudah ada. Gunakan PUT untuk mengubahnya.', 409);
        }

        return ResponseHelper::success(
            new SettingResource($setting),
            'Pengaturan notifikasi berhasil dibuat.',
            201
        );
    }

    #[OA\Get(
        path: '/api/settings/{id}',
        summary: 'Ambil pengaturan notifikasi',
        security: [['bearerAuth' => []]],
        tags: ['Settings'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Pengaturan berhasil diambil'),
            new OA\Response(response: 401, description: 'Unauthenticated', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Akses ditolak', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Tidak ditemukan', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function show(Setting $setting): JsonResponse
    {
        $this->pastikanPemilik($setting);

        return ResponseHelper::success(
            new SettingResource($setting),
            'Pengaturan notifikasi berhasil diambil.'
        );
    }

    #[OA\Put(
        path: '/api/settings/{id}',
        summary: 'Ubah pengaturan notifikasi',
        security: [['bearerAuth' => []]],
        tags: ['Settings'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(example: ['settings' => ['notifications' => ['wishlist_delay_ended' => false]]])
        ),
        responses: [
            new OA\Response(response: 200, description: 'Pengaturan berhasil diperbarui'),
            new OA\Response(response: 401, description: 'Unauthenticated', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Akses ditolak', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Tidak ditemukan', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Validasi gagal', content: new OA\JsonContent(ref: '#/components/schemas/ValidationErrorResponse')),
        ]
    )]
    public function update(UpdateSettingRequest $request, Setting $setting): JsonResponse
    {
        $setting = $this->settingService->updateNotifications($setting, $request->validated());

        return ResponseHelper::success(
            new SettingResource($setting),
            'Pengaturan notifikasi berhasil diperbarui.'
        );
    }

    #[OA\Delete(
        path: '/api/settings/{id}',
        summary: 'Hapus pengaturan',
        security: [['bearerAuth' => []]],
        tags: ['Settings'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Pengaturan berhasil dihapus'),
            new OA\Response(response: 401, description: 'Unauthenticated', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Akses ditolak', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Tidak ditemukan', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function destroy(Setting $setting): JsonResponse
    {
        $this->pastikanPemilik($setting);

        $this->settingService->delete((string) $setting->id);

        return ResponseHelper::success(null, 'Pengaturan berhasil dihapus');
    }

    private function pastikanPemilik(Setting $setting): void
    {
        abort_if((string) $setting->user_id !== (string) auth()->id(), 403, 'Akses ditolak');
    }
}