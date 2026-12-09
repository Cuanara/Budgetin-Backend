<?php

namespace App\Repositories\Contracts;

use App\Models\DatabaseBackup;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends BaseRepositoryInterface<DatabaseBackup>
 */
interface DatabaseBackupRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function createLog(array $data): DatabaseBackup;

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateLog(DatabaseBackup $backup, array $data): DatabaseBackup;

    public function findLatestSuccessful(): ?DatabaseBackup;

    public function findByFileName(string $fileName): ?DatabaseBackup;

    /**
     * @return Collection<int, DatabaseBackup>
     */
    public function getRecentLogs(int $limit = 10, bool $withTrashed = true): Collection;

    public function softDeleteByFileName(string $fileName): int;
}
