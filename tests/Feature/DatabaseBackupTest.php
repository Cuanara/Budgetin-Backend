<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DatabaseBackup;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseBackupTest extends TestCase
{
    use RefreshDatabase;

    private string $tempBackupDir;

    /**
     * Override transaksi RefreshDatabase karena perintah DDL (DROP/CREATE TABLE)
     * saat db:restore melakukan implicit commit pada MySQL.
     */
    public function beginDatabaseTransaction(): void {}

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempBackupDir = storage_path('framework/testing/backups_test');
        $this->cleanBackupDirectory();

        Config::set('backup.storage_path', $this->tempBackupDir);
        Config::set('backup.compress', true);
        Config::set('backup.retention_days', 14);
        Config::set('backup.max_storage_mb', 500);
        Config::set('backup.max_storage_bytes', null);
        Config::set('backup.connection', null);

        $this->resetTables();
    }

    protected function tearDown(): void
    {
        $this->cleanBackupDirectory();
        $this->resetTables();

        parent::tearDown();
    }

    public function test_backup_command_creates_compressed_file_and_records_success_status(): void
    {
        User::factory()->create([
            'name' => 'Derrel Tester',
            'email' => 'derrel.backup@example.com',
        ]);

        $this->artisan('db:backup')
            ->assertExitCode(0);

        $backup = DatabaseBackup::query()->latest('backup_at')->first();

        $this->assertNotNull($backup);
        $this->assertSame('success', $backup->status);
        $this->assertNotNull($backup->file_name);
        $this->assertStringEndsWith('.sql.gz', (string) $backup->file_name);
        $this->assertGreaterThan(0, $backup->file_size);
        $this->assertNull($backup->error_message);
        $this->assertNotNull($backup->file_path);
        $this->assertFileExists((string) $backup->file_path);

        $compressedContent = (string) file_get_contents((string) $backup->file_path);
        $decodedSql = gzdecode($compressedContent);

        $this->assertIsString($decodedSql);
        $this->assertStringContainsString('CREATE TABLE', $decodedSql);
        $this->assertStringContainsString('derrel.backup@example.com', $decodedSql);
        $this->assertStringNotContainsString('CREATE TABLE `database_backups`', $decodedSql);
    }

    public function test_failed_backup_records_failed_status_and_error_message(): void
    {
        Config::set('database.connections.invalid_backup_conn', [
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => '3306',
            'database' => 'non_existent_budgetin_database_xyz',
            'username' => 'invalid_user_xyz',
            'password' => 'wrong_password_xyz',
        ]);
        Config::set('backup.connection', 'invalid_backup_conn');

        $this->artisan('db:backup')
            ->assertExitCode(1);

        $backup = DatabaseBackup::query()->latest('backup_at')->first();

        $this->assertNotNull($backup);
        $this->assertSame('failed', $backup->status);
        $this->assertSame(0, $backup->file_size);
        $this->assertNull($backup->file_path);
        $this->assertNotEmpty($backup->error_message);
    }

    public function test_retention_policy_automatically_deletes_expired_backup_files(): void
    {
        Config::set('backup.retention_days', 7);

        $this->artisan('db:backup')->assertExitCode(0);
        $oldBackup = DatabaseBackup::query()->firstOrFail();
        $oldPath = (string) $oldBackup->file_path;

        $this->assertFileExists($oldPath);
        touch($oldPath, Carbon::now()->subDays(10)->getTimestamp());

        $this->artisan('db:backup')->assertExitCode(0);

        $this->assertFileDoesNotExist($oldPath);
        $this->assertSoftDeleted('database_backups', ['id' => $oldBackup->id]);

        $activeBackups = DatabaseBackup::query()->where('status', 'success')->get();
        $this->assertCount(1, $activeBackups);
        $this->assertFileExists((string) $activeBackups->first()?->file_path);
    }

    public function test_storage_capacity_limit_prunes_oldest_backups_when_exceeded(): void
    {
        $this->artisan('db:backup')->assertExitCode(0);
        $firstBackup = DatabaseBackup::query()->orderBy('created_at')->firstOrFail();
        $firstPath = (string) $firstBackup->file_path;
        touch($firstPath, Carbon::now()->subMinutes(10)->getTimestamp());

        // Set batas maksimum sedikit di atas ukuran 1 file backup agar file lama otomatis terhapus saat backup baru dibuat
        Config::set('backup.max_storage_bytes', $firstBackup->file_size + 32);

        $this->artisan('db:backup')->assertExitCode(0);

        $this->assertFileDoesNotExist($firstPath);
        $this->assertSoftDeleted('database_backups', ['id' => $firstBackup->id]);

        $latestBackup = DatabaseBackup::query()->latest('created_at')->firstOrFail();
        $this->assertFileExists((string) $latestBackup->file_path);
    }

    public function test_restore_command_recovers_deleted_and_modified_records_and_preserves_backup_logs(): void
    {
        $user = User::factory()->create([
            'name' => 'Nadia Budgetin',
            'email' => 'nadia@budgetin.test',
        ]);

        $wallet = Wallet::create([
            'user_id' => $user->id,
            'name' => "Dompet Utama; 'Tabungan' & Harian",
            'balance' => 2750000,
        ]);

        $category = Category::create([
            'name' => 'Transportasi; KRL',
            'type' => 'expense',
            'color' => '#2563EB',
        ]);

        $this->artisan('db:backup')->assertExitCode(0);
        $backup = DatabaseBackup::query()->where('status', 'success')->firstOrFail();

        // Simulasi kerusakan / perubahan data setelah backup
        $wallet->update([
            'name' => 'Dompet Berubah',
            'balance' => 10000,
        ]);
        $category->forceDelete();
        $rogueUser = User::factory()->create([
            'email' => 'rogue.after.backup@budgetin.test',
        ]);

        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
        $this->assertDatabaseHas('users', ['id' => $rogueUser->id]);

        // Jalankan restore database
        $this->artisan('db:restore', ['--force' => true])
            ->assertExitCode(0);

        // Verifikasi seluruh data kembali seperti kondisi saat backup
        $restoredWallet = Wallet::query()->find($wallet->id);
        $this->assertNotNull($restoredWallet);
        $this->assertSame("Dompet Utama; 'Tabungan' & Harian", $restoredWallet->name);
        $this->assertEquals(2750000, (float) $restoredWallet->balance);

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'Transportasi; KRL',
        ]);
        $this->assertDatabaseMissing('users', [
            'id' => $rogueUser->id,
        ]);

        // Verifikasi catatan log backup tetap utuh setelah restore
        $this->assertDatabaseHas('database_backups', [
            'id' => $backup->id,
            'status' => 'success',
        ]);

        $this->artisan('db:backup-status')
            ->assertExitCode(0);
    }

    private function cleanBackupDirectory(): void
    {
        if (! is_dir($this->tempBackupDir)) {
            return;
        }

        $entries = scandir($this->tempBackupDir);
        if ($entries === false) {
            return;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $this->tempBackupDir.DIRECTORY_SEPARATOR.$entry;
            if (is_file($path)) {
                @unlink($path);
            }
        }

        @rmdir($this->tempBackupDir);
    }

    private function resetTables(): void
    {
        $pdo = DB::connection()->getPdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0;');

        $tables = [
            'database_backups',
            'savings_deposits',
            'wishlists',
            'savings_goals',
            'budget_allocations',
            'budgets',
            'transactions',
            'subcategories',
            'categories',
            'wallets',
            'users',
        ];

        foreach ($tables as $table) {
            try {
                DB::table($table)->truncate();
            } catch (\Throwable) {
                // Abaikan jika tabel belum ada
            }
        }

        $pdo->exec('SET FOREIGN_KEY_CHECKS=1;');
    }
}
