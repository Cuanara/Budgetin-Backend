<?php

namespace App\Repositories;

use App\Models\Subcategory;
use App\Repositories\Contracts\SubcategoryRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class SubcategoryRepository extends BaseRepository implements SubcategoryRepositoryInterface
{
    protected function model(): string
    {
        return Subcategory::class;
    }

    /**
     * Mengambil seluruh subkategori berdasarkan kategori utama.
     *
     * @return Collection<int, Subcategory>
     */
    public function getByCategory(string $categoryId): Collection
    {
        return $this->model
            ->newQuery()
            ->where('category_id', $categoryId)
            ->get();
    }

    /**
     * Mencari subkategori berdasarkan ID dan kategori induknya.
     */
    public function findByCategory(
        string $categoryId,
        string $subcategoryId
    ): ?Subcategory {
        return $this->model
            ->newQuery()
            ->where('category_id', $categoryId)
            ->where('id', $subcategoryId)
            ->first();
    }
}

