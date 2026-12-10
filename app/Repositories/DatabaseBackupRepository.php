<?php

namespace App\Repositories;

use App\Models\DatabaseBackup;
use App\Repositories\Contracts\DatabaseBackupRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends BaseRepository<DatabaseBackup>
 */
class DatabaseBackupRepository extends BaseRepository implements DatabaseBackupRepositoryInterface
{
    protected function model(): string
    {
        return DatabaseBackup::class;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createLog(array $data): DatabaseBackup
    {
        /** @var DatabaseBackup $backup */
        $backup = $this->model->newQuery()->create($data);

        return $backup;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateLog(DatabaseBackup $backup, array $data): DatabaseBackup
    {
        $backup->update($data);

        return $backup->refresh();
    }

    public function findLatestSuccessful(): ?DatabaseBackup
    {
        /** @var DatabaseBackup|null $backup */
        $backup = $this->model
            ->newQuery()
            ->where('status', 'success')
            ->whereNotNull('file_path')
            ->orderByDesc('backup_at')
            ->orderByDesc('created_at')
            ->first();

        return $backup;
    }

    public function findByFileName(string $fileName): ?DatabaseBackup
    {
        /** @var DatabaseBackup|null $backup */
        $backup = $this->model
            ->newQuery()
            ->where('file_name', $fileName)
            ->orderByDesc('backup_at')
            ->first();

        return $backup;
    }

    /**
     * @return Collection<int, DatabaseBackup>
     */
    public function getRecentLogs(int $limit = 10, bool $withTrashed = true): Collection
    {
        $query = $withTrashed
            ? DatabaseBackup::withTrashed()
            : $this->model->newQuery();

        /** @var Collection<int, DatabaseBackup> $logs */
        $logs = $query
            ->orderByDesc('backup_at')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();

        return $logs;
    }

    public function softDeleteByFileName(string $fileName): int
    {
        /** @var int $deleted */
        $deleted = $this->model
            ->newQuery()
            ->where('file_name', $fileName)
            ->delete();

        return (int) $deleted;
    }
}
