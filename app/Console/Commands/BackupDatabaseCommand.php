<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackupService;
use Illuminate\Console\Command;
use Throwable;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'db:backup {--no-compress : Simpan hasil backup dalam format .sql tanpa kompresi gzip}';

    protected $description = 'Menjalankan proses backup database otomatis beserta kebijakan retensi';

    public function handle(DatabaseBackupService $backupService): int
    {
        $compress = $this->option('no-compress') ? false : null;

        try {
            $backup = $backupService->runBackup($compress);
            $sizeFormatted = $this->formatBytes($backup->file_size);

            $this->info("Backup database berhasil dibuat: {$backup->file_name} ({$sizeFormatted}).");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Backup database gagal: '.$e->getMessage());

            return self::FAILURE;
        }
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2).' MB';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 2).' KB';
        }

        return $bytes.' B';
    }
}
