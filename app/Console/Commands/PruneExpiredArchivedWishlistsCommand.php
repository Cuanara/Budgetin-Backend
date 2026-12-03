<?php

namespace App\Console\Commands;

use App\Services\WishlistService;
use Illuminate\Console\Command;

class PruneExpiredArchivedWishlistsCommand extends Command
{
    protected $signature = 'wishlists:prune-archived {--days=30 : Batas hari item berada di arsip sebelum dihapus}';

    protected $description = 'Menghapus wishlist berstatus archived yang sudah melewati batas hari penyimpanan';

    public function handle(WishlistService $wishlistService): int
    {
        $days = max(1, (int) $this->option('days'));
        $deletedCount = $wishlistService->pruneExpiredArchived($days);

        $this->info("Berhasil menghapus {$deletedCount} wishlist arsip yang melewati {$days} hari.");

        return self::SUCCESS;
    }
}
