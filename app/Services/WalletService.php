<?php

namespace App\Services;

use App\Models\Wallet;
use App\Repositories\Contracts\WalletRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class WalletService extends BaseService
{
    public function __construct(
        protected WalletRepositoryInterface $walletRepository
    ) {
        parent::__construct($walletRepository);
    }

    /**
     * Mengambil seluruh wallet milik user.
     *
     * @return Collection<int, Wallet>
     */
    public function getWallets(string $userId): Collection
    {
        return $this->walletRepository->getByUser($userId);
    }
}