<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Subcategory;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use App\Repositories\Contracts\SubcategoryRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class SubcategoryService extends BaseService
{
     public function __construct(
        protected SubcategoryRepositoryInterface $subcategoryRepository,
        protected CategoryRepositoryInterface $categoryRepository
    ) {
        parent::__construct($subcategoryRepository);
    }

    /**
     * Mengambil subkategori dari kategori milik user.
     *
     * @return Collection<int, Subcategory>
     */
    public function getSubcategories(
        string $userId,
        string $categoryId
    ): Collection {
        $this->findOwnedCategory($userId, $categoryId);

        return $this->subcategoryRepository->getByCategory($categoryId);
    }

    /**
     * Membuat subkategori baru.
     *
     * @param array<string, mixed> $data
     */
    public function createSubcategory(
        string $userId,
        string $categoryId,
        array $data
    ): Subcategory {
        $this->findOwnedCategory($userId, $categoryId);

        $data['category_id'] = $categoryId;

        return $this->subcategoryRepository->create($data);
    }

    /**
     * Memperbarui subkategori.
     *
     * @param array<string, mixed> $data
     */
    public function updateSubcategory(
        string $userId,
        string $categoryId,
        string $subcategoryId,
        array $data
    ): Subcategory {
        $this->findOwnedCategory($userId, $categoryId);

        $subcategory = $this->subcategoryRepository->findByCategory(
            $categoryId,
            $subcategoryId
        );

        if (! $subcategory) {
            throw (new ModelNotFoundException())
                ->setModel(Subcategory::class, [$subcategoryId]);
        }

        $subcategory->update($data);

        return $subcategory->refresh();
    }

    /**
     * Menghapus subkategori.
     */
    public function deleteSubcategory(
        string $userId,
        string $categoryId,
        string $subcategoryId
    ): bool {
        $this->findOwnedCategory($userId, $categoryId);

        $subcategory = $this->subcategoryRepository->findByCategory(
            $categoryId,
            $subcategoryId
        );

        if (! $subcategory) {
            throw (new ModelNotFoundException())
                ->setModel(Subcategory::class, [$subcategoryId]);
        }

        return (bool) $subcategory->delete();
    }

    /**
     * Memastikan kategori merupakan milik user.
     */
    private function findOwnedCategory(
        string $userId,
        string $categoryId
    ): Category {
        $category = $this->categoryRepository->findByUser(
            $userId,
            $categoryId
        );

        if (! $category) {
            throw (new ModelNotFoundException())
                ->setModel(Category::class, [$categoryId]);
        }

        return $category;
    }
}