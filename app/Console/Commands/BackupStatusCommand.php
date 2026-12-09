<?php

namespace App\Console\Commands;

use App\Models\DatabaseBackup;
use App\Services\DatabaseBackupService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class BackupStatusCommand extends Command
{
    protected $signature = 'db:backup-status
        {--limit=10 : Jumlah riwayat backup terbaru yang ditampilkan}
        {--full : Tampilkan kolom ID UUID dan pesan error secara penuh}';

    protected $description = 'Menampilkan status penyimpanan dan riwayat proses backup database';

    public function handle(DatabaseBackupService $backupService): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $showFull = (bool) $this->option('full');
        $summary = $backupService->getStatusSummary($limit);

        $storagePath = is_string($summary['storage_path'] ?? null) ? $summary['storage_path'] : '-';
        $scheduleTime = is_string($summary['schedule_time'] ?? null) ? $summary['schedule_time'] : '02:00';
        $retentionDays = is_int($summary['retention_days'] ?? null) ? $summary['retention_days'] : 14;
        $usedBytes = is_int($summary['used_storage_bytes'] ?? null) ? $summary['used_storage_bytes'] : 0;
        $maxBytes = is_int($summary['max_storage_bytes'] ?? null) ? $summary['max_storage_bytes'] : 0;
        $activeFiles = is_int($summary['active_files_count'] ?? null) ? $summary['active_files_count'] : 0;

        $this->newLine();
        $this->info('Status Sistem Backup Database Budgetin');
        $this->table(
            ['Pengaturan', 'Nilai'],
            [
                ['Lokasi Penyimpanan', $storagePath],
                ['Jadwal Otomatis', "Setiap hari pukul {$scheduleTime} WIB"],
                ['Masa Retensi', "{$retentionDays} hari"],
                ['Kapasitas Terpakai', "{$this->formatBytes($usedBytes)} / {$this->formatBytes($maxBytes)} ({$activeFiles} file aktif)"],
            ]
        );

        /** @var Collection<int, DatabaseBackup> $logs */
        $logs = $summary['logs'];

        if ($logs->isEmpty()) {
            $this->comment('Belum ada riwayat backup database yang tercatat.');

            return self::SUCCESS;
        }

        $this->newLine();
        $this->info('Riwayat Backup Terbaru');

        $rows = [];
        foreach ($logs as $index => $log) {
            $statusLabel = $log->trashed() ? "{$log->status} (pruned)" : $log->status;
            $timeWib = $log->backup_at->timezone('Asia/Jakarta')->format('Y-m-d H:i:s');
            $errorText = $log->error_message ?? '-';

            if ($showFull) {
                $rows[] = [
                    $log->id,
                    $timeWib,
                    $statusLabel,
                    $log->file_name ?? '-',
                    $this->formatBytes($log->file_size),
                    $errorText,
                ];
            } else {
                $rows[] = [
                    (string) ($index + 1),
                    $timeWib,
                    $statusLabel,
                    $log->file_name ?? '-',
                    $this->formatBytes($log->file_size),
                    Str::limit($errorText, 24),
                ];
            }
        }

        $headers = $showFull
            ? ['ID', 'Waktu (WIB)', 'Status', 'Nama File', 'Ukuran', 'Error']
            : ['No', 'Waktu (WIB)', 'Status', 'Nama File', 'Ukuran', 'Error'];

        $this->table($headers, $rows);

        return self::SUCCESS;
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
