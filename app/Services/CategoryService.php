<?php

namespace App\Services;

use App\Models\Category;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class CategoryService extends BaseService
{
    public function __construct(
        protected CategoryRepositoryInterface $categoryRepository
    ) {
        parent::__construct($categoryRepository);
    }

    /**
     * Mengambil kategori milik user.
     *
     * @return Collection<int, Category>
     */
    public function getCategories(string $userId): Collection
    {
        return $this->categoryRepository->getByUser($userId);
    }

    /**
     * Mengambil kategori berdasarkan jenisnya.
     *
     * @return Collection<int, Category>
     */
    public function getCategoriesByType(
        string $userId,
        string $type
    ): Collection {
        return $this->categoryRepository->getByUserAndType(
            $userId,
            $type
        );
    }

    /**
     * Membuat kategori baru untuk user.
     *
     * @param array<string, mixed> $data
     */
    public function createCategory(
        string $userId,
        array $data
    ): Category {
        $data['user_id'] = $userId;

        return $this->categoryRepository->create($data);
    }

    /**
     * Memperbarui kategori milik user.
     *
     * @param array<string, mixed> $data
     */
    public function updateCategory(
        string $userId,
        string $categoryId,
        array $data
    ): Category {
        $category = $this->categoryRepository->findByUser(
            $userId,
            $categoryId
        );

        if (! $category) {
            throw (new ModelNotFoundException())
                ->setModel(Category::class, [$categoryId]);
        }

        $category->update($data);

        return $category->refresh();
    }

    /**
     * Menghapus kategori milik user.
     */
    public function deleteCategory(
        string $userId,
        string $categoryId
    ): bool {
        $category = $this->categoryRepository->findByUser(
            $userId,
            $categoryId
        );

        if (! $category) {
            throw (new ModelNotFoundException())
                ->setModel(Category::class, [$categoryId]);
        }

        // Soft delete seluruh subkategori terlebih dahulu.
        $category->subcategories()->delete();

        return (bool) $category->delete();
    }
}
