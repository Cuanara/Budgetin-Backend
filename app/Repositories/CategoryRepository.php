<?php

namespace App\Repositories;

use App\Models\Category;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class CategoryRepository extends BaseRepository implements CategoryRepositoryInterface
{
    protected function model(): string
    {
        return Category::class;
    }

    /**
     * Mengambil seluruh kategori milik user.
     *
     * @return Collection<int, Category>
     */
    public function getByUser(string $userId): Collection
    { 
        return $this->model
            ->newQuery()
            ->where(function ($query) use ($userId) {
                $query->whereNull('user_id')
                    ->orWhere('user_id', $userId);
            })
            ->with('subcategories')
            ->get();
    }

    /**
     * Mengambil kategori berdasarkan user dan jenisnya.
     *
     * @return Collection<int, Category>
     */
    public function getByUserAndType(
        string $userId,
        string $type
    ): Collection {
        return $this->model
            ->newQuery()
            ->where(function ($query) use ($userId) {
                $query->whereNull('user_id')
                    ->orWhere('user_id', $userId);
            })
            ->where('type', $type)
            ->with('subcategories')
            ->get();
    }


    /**
     * Mencari kategori berdasarkan ID dan pemiliknya.
     */
    public function findByUser(
        string $userId,
        string $categoryId
    ): ?Category {
        return $this->model
            ->newQuery()
            ->where('user_id', $userId)
            ->where('id', $categoryId)
            ->first();
    }
}
