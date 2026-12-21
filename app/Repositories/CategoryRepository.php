<?php

namespace App\Repositories;

use App\Models\Category;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * @extends BaseRepository<Category>
 */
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
        $query = $this->model->newQuery();

        if ($this->hasUserIdColumn()) {
            $query->where(function ($q) use ($userId): void {
                $q->whereNull('user_id')
                    ->orWhere('user_id', $userId);
            });
        }

        return $query->with('subcategories')->get();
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
        $query = $this->model->newQuery();

        if ($this->hasUserIdColumn()) {
            $query->where(function ($q) use ($userId): void {
                $q->whereNull('user_id')
                    ->orWhere('user_id', $userId);
            });
        }

        return $query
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
        $query = $this->model->newQuery()->where('id', $categoryId);

        if ($this->hasUserIdColumn()) {
            $query->where('user_id', $userId);
        }

        return $query->first();
    }

    private function hasUserIdColumn(): bool
    {
        return Schema::hasColumn('categories', 'user_id');
    }
}
