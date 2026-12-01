<?php

namespace App\Repositories\Contracts;

use App\Models\Wishlist;

/**
 * @extends BaseRepositoryInterface<Wishlist>
 */
interface WishlistRepositoryInterface extends BaseRepositoryInterface
{
    public function chunkDelayEnded(string $date, int $size, callable $callback): bool;

    public function claimPendingDecision(string $id): bool;
}
