<?php

namespace App\Repositories\Contracts;

use App\Models\Subcategory;
use Illuminate\Database\Eloquent\Collection;

interface SubcategoryRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Mengambil semua subkategori berdasarkan kategori utama.
     *
     * @return Collection<int, Subcategory>
     */
    public function getByCategory(string $categoryId): Collection;

    /**
     * Mencari subkategori berdasarkan ID dan kategori induknya.
     */
    public function findByCategory(
        string $categoryId,
        string $subcategoryId
    ): ?Subcategory;
}
