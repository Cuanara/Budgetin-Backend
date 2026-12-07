<?php

namespace App\Http\Controllers\Api;

use App\Helpers\AuthContextHelper;
use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\SubcategoryRequest;
use App\Http\Resources\SubcategoryResource;
use App\Services\SubcategoryService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use OpenApi\Attributes as OA;

class SubcategoryController extends Controller
{
    public function __construct(
        private SubcategoryService $subcategoryService
    ) {}

    #[OA\Get(
        path: '/api/categories/{category}/subcategories',
        summary: 'Daftar subkategori berdasarkan kategori',
        tags: ['Subcategories'],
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
            new OA\Response(response: 200, description: 'Daftar subkategori berhasil diambil'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Kategori tidak ditemukan'),
        ]
    )]
    public function index(string $category): JsonResponse
    {
        try {
            $userId = AuthContextHelper::userLogin()->id();

            if ($userId === null) {
                return ResponseHelper::error('Unauthenticated', 401);
            }

            $subcategories = $this->subcategoryService->getSubcategories(
                (string) $userId,
                $category
            );

            return ResponseHelper::success(
                SubcategoryResource::collection($subcategories),
                'Daftar subkategori berhasil diambil.'
            );
        } catch (ModelNotFoundException $e) {
            return ResponseHelper::error('Kategori tidak ditemukan.', 404);
        } catch (\Throwable $e) {
            Log::error('Error saat mengambil subkategori: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return ResponseHelper::error('Terjadi kesalahan pada server', 500);
        }
    }

    #[OA\Post(
        path: '/api/categories/{category}/subcategories',
        summary: 'Tambah subkategori',
        tags: ['Subcategories'],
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
                required: ['name'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', example: 'Makanan berat'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Subkategori berhasil ditambahkan'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Kategori tidak ditemukan'),
            new OA\Response(response: 422, description: 'Validasi gagal'),
        ]
    )]
    public function store(SubcategoryRequest $request, string $category): JsonResponse
    {
        try {
            $userId = AuthContextHelper::userLogin()->id();

            if ($userId === null) {
                return ResponseHelper::error('Unauthenticated', 401);
            }

            $subcategory = $this->subcategoryService->createSubcategory(
                (string) $userId,
                $category,
                $request->validated()
            );

            return ResponseHelper::success(
                new SubcategoryResource($subcategory),
                'Subkategori berhasil ditambahkan.',
                201
            );
        } catch (ModelNotFoundException $e) {
            return ResponseHelper::error('Kategori tidak ditemukan.', 404);
        } catch (\Throwable $e) {
            Log::error('Error saat menambahkan subkategori: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return ResponseHelper::error('Terjadi kesalahan pada server', 500);
        }
    }

    #[OA\Put(
        path: '/api/categories/{category}/subcategories/{subcategory}',
        summary: 'Perbarui subkategori',
        tags: ['Subcategories'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(
                name: 'category',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'string', format: 'uuid')
            ),
            new OA\Parameter(
                name: 'subcategory',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'string', format: 'uuid')
            ),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', example: 'Makanan ringan'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Subkategori berhasil diperbarui'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Subkategori atau kategori tidak ditemukan'),
            new OA\Response(response: 422, description: 'Validasi gagal'),
        ]
    )]
    public function update(
        SubcategoryRequest $request,
        string $category,
        string $subcategory
    ): JsonResponse {
        try {
            $userId = AuthContextHelper::userLogin()->id();

            if ($userId === null) {
                return ResponseHelper::error('Unauthenticated', 401);
            }

            $updatedSubcategory = $this->subcategoryService->updateSubcategory(
                (string) $userId,
                $category,
                $subcategory,
                $request->validated()
            );

            return ResponseHelper::success(
                new SubcategoryResource($updatedSubcategory),
                'Subkategori berhasil diperbarui.'
            );
        } catch (ModelNotFoundException $e) {
            return ResponseHelper::error('Subkategori atau kategori tidak ditemukan.', 404);
        } catch (\Throwable $e) {
            Log::error('Error saat memperbarui subkategori: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return ResponseHelper::error('Terjadi kesalahan pada server', 500);
        }
    }

    #[OA\Delete(
        path: '/api/categories/{category}/subcategories/{subcategory}',
        summary: 'Hapus subkategori',
        tags: ['Subcategories'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(
                name: 'category',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'string', format: 'uuid')
            ),
            new OA\Parameter(
                name: 'subcategory',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'string', format: 'uuid')
            ),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Subkategori berhasil dihapus'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Subkategori atau kategori tidak ditemukan'),
        ]
    )]
    public function destroy(string $category, string $subcategory): JsonResponse
    {
        try {
            $userId = AuthContextHelper::userLogin()->id();

            if ($userId === null) {
                return ResponseHelper::error('Unauthenticated', 401);
            }

            $this->subcategoryService->deleteSubcategory(
                (string) $userId,
                $category,
                $subcategory
            );

            return ResponseHelper::success(
                null,
                'Subkategori berhasil dihapus.'
            );
        } catch (ModelNotFoundException $e) {
            return ResponseHelper::error('Subkategori atau kategori tidak ditemukan.', 404);
        } catch (\Throwable $e) {
            Log::error('Error saat menghapus subkategori: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return ResponseHelper::error('Terjadi kesalahan pada server', 500);
        }
    }
}
