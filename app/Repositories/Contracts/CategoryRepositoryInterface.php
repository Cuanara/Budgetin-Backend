<?php

namespace App\Repositories\Contracts;

use App\Models\Category;
use Illuminate\Database\Eloquent\Collection;

interface CategoryRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Mengambil kategori milik user.
     *
     * @return Collection<int, Category>
     */
    public function getByUser(string $userId): Collection;

    /**
     * Mengambil kategori berdasarkan user dan jenis kategori.
     */
    public function getByUserAndType(string $userId, string $type): Collection;

    /**
     * Mencari kategori berdasarkan ID dan pemiliknya.
     */
    public function findByUser(string $userId, string $categoryId): ?Category;
}
