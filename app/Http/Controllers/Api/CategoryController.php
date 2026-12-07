<?php

namespace App\Http\Controllers\Api;

use App\Helpers\AuthContextHelper;
use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\CategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Services\CategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use OpenApi\Attributes as OA;

class CategoryController extends Controller
{
    public function __construct(
        private CategoryService $categoryService
    ) {}

    #[OA\Get(
        path: '/api/categories',
        summary: 'Daftar kategori pengguna',
        tags: ['Categories'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Daftar kategori berhasil diambil'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 500, description: 'Terjadi kesalahan pada server'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        try {
            $userId = AuthContextHelper::userLogin()->id();

            if ($userId === null) {
                return ResponseHelper::error('Unauthenticated', 401);
            }

            $type = $request->query('type');

            $categories = $type
                ? $this->categoryService->getCategoriesByType((string) $userId, $type)
                : $this->categoryService->getCategories((string) $userId);

            return ResponseHelper::success(
                CategoryResource::collection($categories),
                'Daftar kategori berhasil diambil.'
            );
        } catch (\Throwable $e) {
            Log::error('Error saat mengambil kategori: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return ResponseHelper::error('Terjadi kesalahan pada server', 500);
        }
    }

    #[OA\Post(
        path: '/api/categories',
        summary: 'Tambah kategori',
        tags: ['Categories'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'type'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', example: 'Makanan'),
                    new OA\Property(property: 'type', type: 'string', enum: ['income', 'expense'], example: 'expense'),
                    new OA\Property(property: 'color', type: 'string', nullable: true, example: '#10B981'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Kategori berhasil ditambahkan'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 422, description: 'Validasi gagal'),
            new OA\Response(response: 500, description: 'Terjadi kesalahan pada server'),
        ]
    )]
    public function store(CategoryRequest $request): JsonResponse
    {
        try {
            $userId = AuthContextHelper::userLogin()->id();

            if ($userId === null) {
                return ResponseHelper::error('Unauthenticated', 401);
            }

            $category = $this->categoryService->createCategory(
                (string) $userId,
                $request->validated()
            );

            return ResponseHelper::success(
                new CategoryResource($category),
                'Kategori berhasil ditambahkan.',
                201
            );
        } catch (\Throwable $e) {
            Log::error('Error saat menambahkan kategori: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return ResponseHelper::error('Terjadi kesalahan pada server', 500);
        }
    }

    #[OA\Put(
        path: '/api/categories/{category}',
        summary: 'Perbarui kategori',
        tags: ['Categories'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(
                name: 'category',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'string', format: 'uuid')
            ),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'type'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', example: 'Makanan'),
                    new OA\Property(property: 'type', type: 'string', enum: ['income', 'expense'], example: 'expense'),
                    new OA\Property(property: 'color', type: 'string', nullable: true, example: '#10B981'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Kategori berhasil diperbarui'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Kategori tidak ditemukan'),
            new OA\Response(response: 422, description: 'Validasi gagal'),
        ]
    )]
    public function update(CategoryRequest $request, string $category): JsonResponse
    {
        try {
            $userId = AuthContextHelper::userLogin()->id();

            if ($userId === null) {
                return ResponseHelper::error('Unauthenticated', 401);
            }

            $updatedCategory = $this->categoryService->updateCategory(
                (string) $userId,
                $category,
                $request->validated()
            );

            return ResponseHelper::success(
                new CategoryResource($updatedCategory),
                'Kategori berhasil diperbarui.'
            );
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return ResponseHelper::error('Kategori tidak ditemukan.', 404);
        } catch (\Throwable $e) {
            Log::error('Error saat memperbarui kategori: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return ResponseHelper::error('Terjadi kesalahan pada server', 500);
        }
    }

    #[OA\Delete(
        path: '/api/categories/{category}',
        summary: 'Hapus kategori',
        tags: ['Categories'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(
                name: 'category',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'string', format: 'uuid')
            ),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Kategori berhasil dihapus'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Kategori tidak ditemukan'),
        ]
    )]
    public function destroy(string $category): JsonResponse
    {
        try {
            $userId = AuthContextHelper::userLogin()->id();

            if ($userId === null) {
                return ResponseHelper::error('Unauthenticated', 401);
            }

            $this->categoryService->deleteCategory(
                (string) $userId,
                $category
            );

            return ResponseHelper::success(
                null,
                'Kategori berhasil dihapus.'
            );
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return ResponseHelper::error('Kategori tidak ditemukan.', 404);
        } catch (\Throwable $e) {
            Log::error('Error saat menghapus kategori: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return ResponseHelper::error('Terjadi kesalahan pada server', 500);
        }
    }
}
