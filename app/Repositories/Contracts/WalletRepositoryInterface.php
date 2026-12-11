<?php

namespace App\Repositories\Contracts;

use App\Models\Wallet;
use Illuminate\Database\Eloquent\Collection;

interface WalletRepositoryInterface extends BaseRepositoryInterface
{
     /**
     * Mengambil seluruh wallet milik user.
     *
     * @return Collection<int, Wallet>
     */
    public function getByUser(string $userId): Collection;
}