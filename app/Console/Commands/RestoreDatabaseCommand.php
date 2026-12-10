<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackupService;
use Illuminate\Console\Command;
use Throwable;

class RestoreDatabaseCommand extends Command
{
    protected $signature = 'db:restore
        {source? : ID backup, nama file, atau path lengkap file backup (kosongkan untuk backup sukses terbaru)}
        {--force : Jalankan pemulihan tanpa konfirmasi interaktif}';

    protected $description = 'Memulihkan database dari file backup .sql atau .sql.gz';

    public function handle(DatabaseBackupService $backupService): int
    {
        if (! $this->option('force')) {
            $confirmed = $this->confirm(
                'Proses pemulihan akan menimpa data saat ini di database. Apakah Anda yakin ingin melanjutkan?',
                false
            );

            if (! $confirmed) {
                $this->warn('Pemulihan database dibatalkan.');

                return self::FAILURE;
            }
        }

        $sourceArg = $this->argument('source');
        $source = is_string($sourceArg) && trim($sourceArg) !== '' ? $sourceArg : null;

        try {
            $result = $backupService->restoreBackup($source);
            $fileName = is_string($result['file_name'] ?? null) ? $result['file_name'] : '-';
            $statements = is_int($result['statements_executed'] ?? null) ? $result['statements_executed'] : 0;

            $this->info("Pemulihan database berhasil dari {$fileName} ({$statements} statement SQL dijalankan).");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Pemulihan database gagal: '.$e->getMessage());

            return self::FAILURE;
        }
    }
}
