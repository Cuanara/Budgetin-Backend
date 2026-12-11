<?php

namespace App\Repositories;

use App\Models\Wallet;
use App\Repositories\Contracts\WalletRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class WalletRepository extends BaseRepository implements WalletRepositoryInterface
{
    protected function model(): string
    {
        return Wallet::class;
    }

    /**
     * Mengambil seluruh wallet milik user.
     *
     * @return Collection<int, Wallet>
     */
    public function getByUser(string $userId): Collection
    {
        return $this->model
            ->newQuery()
            ->where('user_id', $userId)
            ->get();
    }
}