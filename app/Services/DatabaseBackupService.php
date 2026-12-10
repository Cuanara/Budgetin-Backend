<?php

namespace App\Services;

use App\Models\DatabaseBackup;
use App\Repositories\Contracts\DatabaseBackupRepositoryInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use Throwable;

class DatabaseBackupService
{
    public function __construct(
        protected DatabaseBackupRepositoryInterface $backupRepository
    ) {}

    public function runBackup(?bool $compress = null): DatabaseBackup
    {
        $shouldCompress = $compress ?? (bool) config('backup.compress', true);
        if ($shouldCompress && ! function_exists('gzopen')) {
            $shouldCompress = false;
        }

        $now = Carbon::now();
        $nowWib = $now->copy()->timezone('Asia/Jakarta');
        $log = $this->backupRepository->createLog([
            'backup_at' => $now,
            'status' => 'running',
            'file_size' => 0,
        ]);

        $storageDir = $this->ensureStorageDirectory();
        $shortUuid = substr(str_replace('-', '', (string) Str::uuid()), 0, 6);
        $extension = $shouldCompress ? 'sql.gz' : 'sql';
        $fileName = sprintf('backup_%s_%s.%s', $nowWib->format('Y-m-d_His'), $shortUuid, $extension);
        $filePath = $storageDir.DIRECTORY_SEPARATOR.$fileName;

        /** @var resource|null $handle */
        $handle = null;

        try {
            $connectionName = config('backup.connection') ?: config('database.default');
            $connection = DB::connection(is_string($connectionName) ? $connectionName : null);
            $pdo = $connection->getPdo();
            $databaseName = $connection->getDatabaseName();

            $openedHandle = $shouldCompress
                ? gzopen($filePath, 'wb9')
                : fopen($filePath, 'wb');

            if ($openedHandle === false) {
                throw new RuntimeException("Gagal membuat file backup di: {$filePath}");
            }

            $handle = $openedHandle;

            $this->writeChunk($handle, $shouldCompress, "-- Budgetin Automated Database Backup\n");
            $this->writeChunk($handle, $shouldCompress, "-- Database: {$databaseName}\n");
            $this->writeChunk($handle, $shouldCompress, "-- Generated At: {$nowWib->toDateTimeString()} WIB\n\n");
            $this->writeChunk($handle, $shouldCompress, "SET NAMES utf8mb4;\n");
            $this->writeChunk($handle, $shouldCompress, "SET FOREIGN_KEY_CHECKS=0;\n\n");

            $excludedTables = $this->getExcludedTables();
            $tables = $this->listBaseTables($pdo, $excludedTables);
            $chunkSize = max(1, (int) config('backup.chunk_size', 250));

            foreach ($tables as $table) {
                $this->dumpTable($pdo, $table, $handle, $shouldCompress, $chunkSize);
            }

            $this->writeChunk($handle, $shouldCompress, "SET FOREIGN_KEY_CHECKS=1;\n");
            $this->closeHandle($handle, $shouldCompress);
            $handle = null;

            clearstatcache(true, $filePath);
            $fileSize = is_file($filePath) ? (int) filesize($filePath) : 0;

            $updatedLog = $this->backupRepository->updateLog($log, [
                'status' => 'success',
                'file_name' => $fileName,
                'file_path' => $filePath,
                'file_size' => $fileSize,
                'error_message' => null,
            ]);

            $this->pruneBackups($filePath);

            return $updatedLog;
        } catch (Throwable $e) {
            if ($handle !== null) {
                $this->closeHandle($handle, $shouldCompress);
            }

            if (is_file($filePath)) {
                @unlink($filePath);
            }

            $this->backupRepository->updateLog($log, [
                'status' => 'failed',
                'file_name' => $fileName,
                'file_path' => null,
                'file_size' => 0,
                'error_message' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    public function pruneBackups(?string $protectedFilePath = null): int
    {
        $storageDir = $this->getStorageDirectory();
        if (! is_dir($storageDir)) {
            return 0;
        }

        $files = $this->listBackupFiles($storageDir);
        if ($files === []) {
            return 0;
        }

        $normalizedProtected = $protectedFilePath !== null ? $this->normalizePath($protectedFilePath) : null;
        $retentionDays = (int) config('backup.retention_days', 14);
        $cutoffTimestamp = $retentionDays > 0
            ? Carbon::now()->subDays($retentionDays)->getTimestamp()
            : null;

        $deletedCount = 0;
        $remainingFiles = [];

        foreach ($files as $file) {
            $normalizedFile = $this->normalizePath($file);
            $mtime = is_file($file) ? (int) filemtime($file) : 0;

            if (
                $cutoffTimestamp !== null
                && $normalizedFile !== $normalizedProtected
                && $mtime > 0
                && $mtime < $cutoffTimestamp
            ) {
                if (@unlink($file)) {
                    $this->backupRepository->softDeleteByFileName(basename($file));
                    $deletedCount++;

                    continue;
                }
            }

            if (is_file($file)) {
                $remainingFiles[] = [
                    'path' => $file,
                    'normalized' => $normalizedFile,
                    'mtime' => $mtime,
                    'size' => (int) filesize($file),
                ];
            }
        }

        $maxStorageBytes = $this->getMaxStorageBytes();
        if ($maxStorageBytes <= 0 || $remainingFiles === []) {
            return $deletedCount;
        }

        usort($remainingFiles, static function (array $a, array $b): int {
            if ($a['mtime'] === $b['mtime']) {
                return strcmp($a['path'], $b['path']);
            }

            return $a['mtime'] <=> $b['mtime'];
        });

        $totalBytes = 0;
        foreach ($remainingFiles as $item) {
            $totalBytes += $item['size'];
        }

        foreach ($remainingFiles as $item) {
            if ($totalBytes <= $maxStorageBytes) {
                break;
            }

            if ($item['normalized'] === $normalizedProtected) {
                continue;
            }

            if (@unlink($item['path'])) {
                $totalBytes -= $item['size'];
                $this->backupRepository->softDeleteByFileName(basename($item['path']));
                $deletedCount++;
            }
        }

        return $deletedCount;
    }

    /**
     * @return array<string, mixed>
     */
    public function restoreBackup(?string $source = null): array
    {
        [$resolvedPath, $backupRecord] = $this->resolveRestoreSource($source);

        $isCompressed = str_ends_with(strtolower($resolvedPath), '.gz');
        if ($isCompressed && ! function_exists('gzopen')) {
            throw new RuntimeException('Ekstensi zlib tidak tersedia untuk membaca file backup .sql.gz.');
        }

        $connectionName = config('backup.connection') ?: config('database.default');
        $connection = DB::connection(is_string($connectionName) ? $connectionName : null);
        $pdo = $connection->getPdo();

        $handle = $isCompressed
            ? gzopen($resolvedPath, 'rb')
            : fopen($resolvedPath, 'rb');

        if ($handle === false) {
            throw new RuntimeException("Gagal membuka file backup: {$resolvedPath}");
        }

        $excludedTables = $this->getExcludedTables();
        $statementsExecuted = 0;

        try {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0;');
            $statementsExecuted = $this->executeSqlStream($pdo, $handle, $isCompressed, $excludedTables);
        } finally {
            try {
                $pdo->exec('SET FOREIGN_KEY_CHECKS=1;');
            } catch (Throwable) {
                // Abaikan jika koneksi terputus saat teardown error
            }

            $this->closeHandle($handle, $isCompressed);
        }

        return [
            'backup_id' => $backupRecord?->id,
            'file_name' => basename($resolvedPath),
            'file_path' => $resolvedPath,
            'statements_executed' => $statementsExecuted,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getStatusSummary(int $limit = 10): array
    {
        $storageDir = $this->getStorageDirectory();
        $files = is_dir($storageDir) ? $this->listBackupFiles($storageDir) : [];

        $usedBytes = 0;
        foreach ($files as $file) {
            if (is_file($file)) {
                $usedBytes += (int) filesize($file);
            }
        }

        return [
            'storage_path' => $storageDir,
            'schedule_time' => (string) config('backup.schedule_time', '02:00'),
            'retention_days' => (int) config('backup.retention_days', 14),
            'max_storage_bytes' => $this->getMaxStorageBytes(),
            'used_storage_bytes' => $usedBytes,
            'active_files_count' => count($files),
            'logs' => $this->backupRepository->getRecentLogs($limit, true),
        ];
    }

    public function getStorageDirectory(): string
    {
        $configured = config('backup.storage_path');
        $rawPath = is_string($configured) && trim($configured) !== ''
            ? rtrim($configured, '\\/')
            : storage_path('app'.DIRECTORY_SEPARATOR.'backups');

        return str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $rawPath);
    }

    public function getMaxStorageBytes(): int
    {
        $overrideBytes = config('backup.max_storage_bytes');
        if (is_numeric($overrideBytes) && (int) $overrideBytes > 0) {
            return (int) $overrideBytes;
        }

        $maxMb = (int) config('backup.max_storage_mb', 500);

        return max(0, $maxMb) * 1024 * 1024;
    }

    private function ensureStorageDirectory(): string
    {
        $dir = $this->getStorageDirectory();

        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException("Gagal membuat direktori penyimpanan backup: {$dir}");
        }

        return $dir;
    }

    /**
     * @return array<int, string>
     */
    private function getExcludedTables(): array
    {
        $configured = config('backup.excluded_tables', ['database_backups']);
        if (! is_array($configured)) {
            return ['database_backups'];
        }

        $result = [];
        foreach ($configured as $table) {
            if (is_string($table) && $table !== '') {
                $result[] = strtolower($table);
            }
        }

        return $result;
    }

    /**
     * @param  array<int, string>  $excludedTables
     * @return array<int, string>
     */
    private function listBaseTables(PDO $pdo, array $excludedTables): array
    {
        $stmt = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
        if ($stmt === false) {
            throw new RuntimeException('Gagal membaca daftar tabel dari database.');
        }

        $tables = [];
        while (($row = $stmt->fetch(PDO::FETCH_NUM)) !== false) {
            if (isset($row[0]) && is_string($row[0])) {
                if (! in_array(strtolower($row[0]), $excludedTables, true)) {
                    $tables[] = $row[0];
                }
            }
        }

        return $tables;
    }

    /**
     * @param  resource  $handle
     */
    private function dumpTable(PDO $pdo, string $table, $handle, bool $compressed, int $chunkSize): void
    {
        $quotedTable = $this->quoteIdentifier($table);

        $createStmt = $pdo->query("SHOW CREATE TABLE {$quotedTable}");
        if ($createStmt === false) {
            throw new RuntimeException("Gagal membaca struktur tabel {$table}.");
        }

        /** @var array<string, mixed>|false $createRow */
        $createRow = $createStmt->fetch(PDO::FETCH_ASSOC);
        if ($createRow === false) {
            throw new RuntimeException("Struktur CREATE TABLE untuk {$table} kosong.");
        }

        $createSql = null;
        foreach ($createRow as $key => $value) {
            if (stripos($key, 'Create Table') !== false && is_string($value)) {
                $createSql = $value;
                break;
            }
        }

        if ($createSql === null) {
            throw new RuntimeException("Definisi DDL untuk tabel {$table} tidak ditemukan.");
        }

        $this->writeChunk($handle, $compressed, "-- Struktur & Data Tabel: {$table}\n");
        $this->writeChunk($handle, $compressed, "DROP TABLE IF EXISTS {$quotedTable};\n");
        $this->writeChunk($handle, $compressed, $createSql.";\n\n");

        $selectStmt = $pdo->query("SELECT * FROM {$quotedTable}");
        if ($selectStmt === false) {
            throw new RuntimeException("Gagal membaca data dari tabel {$table}.");
        }

        $columnsHeader = null;
        $valuesBatch = [];

        while (($row = $selectStmt->fetch(PDO::FETCH_ASSOC)) !== false) {
            /** @var array<string, mixed> $row */
            if ($columnsHeader === null) {
                $quotedCols = array_map(
                    fn (string $col): string => $this->quoteIdentifier($col),
                    array_keys($row)
                );
                $columnsHeader = implode(', ', $quotedCols);
            }

            $escapedValues = [];
            foreach ($row as $value) {
                $escapedValues[] = $this->formatSqlValue($pdo, $value);
            }

            $valuesBatch[] = '('.implode(', ', $escapedValues).')';

            if (count($valuesBatch) >= $chunkSize) {
                $sql = "INSERT INTO {$quotedTable} ({$columnsHeader}) VALUES\n"
                    .implode(",\n", $valuesBatch).";\n";
                $this->writeChunk($handle, $compressed, $sql);
                $valuesBatch = [];
            }
        }

        if ($valuesBatch !== []) {
            $sql = "INSERT INTO {$quotedTable} ({$columnsHeader}) VALUES\n"
                .implode(",\n", $valuesBatch).";\n";
            $this->writeChunk($handle, $compressed, $sql);
        }

        $this->writeChunk($handle, $compressed, "\n");
    }

    private function formatSqlValue(PDO $pdo, mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (is_scalar($value)) {
            return $pdo->quote((string) $value);
        }

        $encoded = json_encode($value);

        return $pdo->quote($encoded !== false ? $encoded : '');
    }

    private function quoteIdentifier(string $identifier): string
    {
        return '`'.str_replace('`', '``', $identifier).'`';
    }

    /**
     * @param  resource  $handle
     */
    private function writeChunk($handle, bool $compressed, string $content): void
    {
        $written = $compressed
            ? gzwrite($handle, $content)
            : fwrite($handle, $content);

        if ($written === false) {
            throw new RuntimeException('Gagal menulis data ke file backup.');
        }
    }

    /**
     * @param  resource  $handle
     */
    private function closeHandle($handle, bool $compressed): void
    {
        if ($compressed) {
            @gzclose($handle);
        } else {
            @fclose($handle);
        }
    }

    /**
     * @return array<int, string>
     */
    private function listBackupFiles(string $storageDir): array
    {
        $entries = @scandir($storageDir);
        if ($entries === false) {
            return [];
        }

        $files = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $lower = strtolower($entry);
            if (! str_ends_with($lower, '.sql') && ! str_ends_with($lower, '.sql.gz')) {
                continue;
            }

            $fullPath = $storageDir.DIRECTORY_SEPARATOR.$entry;
            if (is_file($fullPath)) {
                $files[] = $fullPath;
            }
        }

        return $files;
    }

    /**
     * @return array{0: string, 1: DatabaseBackup|null}
     */
    private function resolveRestoreSource(?string $source): array
    {
        if ($source === null || trim($source) === '') {
            $latest = $this->backupRepository->findLatestSuccessful();
            if ($latest === null || $latest->file_path === null || ! is_file($latest->file_path)) {
                throw new RuntimeException('Tidak ada backup berstatus sukses yang tersedia untuk dipulihkan.');
            }

            return [$latest->file_path, $latest];
        }

        $trimmed = trim($source);

        $byId = $this->backupRepository->find($trimmed);
        if ($byId !== null && $byId->file_path !== null && is_file($byId->file_path)) {
            return [$byId->file_path, $byId];
        }

        $byFileName = $this->backupRepository->findByFileName($trimmed);
        if ($byFileName !== null && $byFileName->file_path !== null && is_file($byFileName->file_path)) {
            return [$byFileName->file_path, $byFileName];
        }

        $inStoragePath = $this->getStorageDirectory().DIRECTORY_SEPARATOR.basename($trimmed);
        if (is_file($inStoragePath)) {
            $matchedLog = $this->backupRepository->findByFileName(basename($inStoragePath));

            return [$inStoragePath, $matchedLog];
        }

        if (is_file($trimmed)) {
            $matchedLog = $this->backupRepository->findByFileName(basename($trimmed));

            return [$trimmed, $matchedLog];
        }

        throw new RuntimeException("Sumber backup '{$trimmed}' tidak ditemukan.");
    }

    /**
     * @param  resource  $handle
     * @param  array<int, string>  $excludedTables
     */
    private function executeSqlStream(PDO $pdo, $handle, bool $compressed, array $excludedTables): int
    {
        $buffer = '';
        $inSingleQuote = false;
        $inDoubleQuote = false;
        $inBacktick = false;
        $escaped = false;
        $executed = 0;

        while (! ($compressed ? gzeof($handle) : feof($handle))) {
            $line = $compressed ? gzgets($handle) : fgets($handle);
            if ($line === false) {
                break;
            }

            if (! $inSingleQuote && ! $inDoubleQuote && ! $inBacktick && trim($buffer) === '') {
                $trimmedLine = ltrim($line);
                if ($trimmedLine === '' || str_starts_with($trimmedLine, '--') || str_starts_with($trimmedLine, '#')) {
                    continue;
                }
            }

            $length = strlen($line);
            for ($i = 0; $i < $length; $i++) {
                $char = $line[$i];
                $buffer .= $char;

                if ($escaped) {
                    $escaped = false;

                    continue;
                }

                if (($inSingleQuote || $inDoubleQuote) && $char === '\\') {
                    $escaped = true;

                    continue;
                }

                if (! $inDoubleQuote && ! $inBacktick && $char === "'") {
                    $inSingleQuote = ! $inSingleQuote;

                    continue;
                }

                if (! $inSingleQuote && ! $inBacktick && $char === '"') {
                    $inDoubleQuote = ! $inDoubleQuote;

                    continue;
                }

                if (! $inSingleQuote && ! $inDoubleQuote && $char === '`') {
                    $inBacktick = ! $inBacktick;

                    continue;
                }

                if (! $inSingleQuote && ! $inDoubleQuote && ! $inBacktick && $char === ';') {
                    $statement = trim($buffer);
                    $buffer = '';

                    if ($statement !== '' && $statement !== ';' && ! $this->targetsExcludedTable($statement, $excludedTables)) {
                        $pdo->exec($statement);
                        $executed++;
                    }
                }
            }
        }

        $remaining = trim($buffer);
        if ($remaining !== '' && ! $this->targetsExcludedTable($remaining, $excludedTables)) {
            $pdo->exec($remaining);
            $executed++;
        }

        return $executed;
    }

    /**
     * @param  array<int, string>  $excludedTables
     */
    private function targetsExcludedTable(string $statement, array $excludedTables): bool
    {
        foreach ($excludedTables as $excludedTable) {
            $pattern = '/^\s*(?:DROP\s+TABLE(?:\s+IF\s+EXISTS)?|CREATE\s+TABLE(?:\s+IF\s+NOT\s+EXISTS)?|INSERT\s+INTO|REPLACE\s+INTO|TRUNCATE(?:\s+TABLE)?)\s+`?'.preg_quote($excludedTable, '/').'`?\b/i';
            if (preg_match($pattern, $statement) === 1) {
                return true;
            }
        }

        return false;
    }

    private function normalizePath(string $path): string
    {
        $real = realpath($path);

        return strtolower(str_replace('\\', '/', $real !== false ? $real : $path));
    }
}
