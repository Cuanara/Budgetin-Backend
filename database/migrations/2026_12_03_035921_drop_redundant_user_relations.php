<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menghapus relasi ke users yang tidak diperlukan:
 *
 * 1. transactions.user_id   -> pemilik transaksi diambil lewat wallets.user_id
 * 2. categories.user_id     -> kategori tidak lagi terikat ke user
 * 3. savings_goals.user_id  -> savings goal tidak lagi terikat langsung ke user
 *
 * Untuk tiap kolom: foreign key dilepas, index yang memakai kolom itu dihapus,
 * lalu kolomnya di-drop.
 *
 * Sesuai SOP: tanpa aturan cascade / onDelete / onUpdate, ID tetap UUID,
 * migrasi hanya mengubah tabel yang sudah ada.
 *
 * Butuh Laravel 11+ (Schema::getForeignKeys & Schema::getIndexes).
 * BACKUP DATABASE SEBELUM MENJALANKAN: isi kolom user_id yang di-drop akan hilang.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'transactions' => 'user_id',
        'categories' => 'user_id',
        'savings_goals' => 'user_id',
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            $this->dropForeignKeysOn($table, $column);
            $this->dropIndexesOn($table, $column);

            Schema::table($table, function (Blueprint $blueprint) use ($column) {
                $blueprint->dropColumn($column);
            });
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            if (! Schema::hasTable($table) || Schema::hasColumn($table, $column)) {
                continue;
            }

            // Dibuat nullable karena tidak semua data bisa dikembalikan
            // (categories.user_id tidak punya sumber untuk diisi ulang).
            Schema::table($table, function (Blueprint $blueprint) use ($column) {
                $blueprint->char($column, 36)->nullable()->after('id');
            });
        }

        // Isi ulang transactions.user_id dari wallet-nya.
        if (Schema::hasColumn('transactions', 'user_id')) {
            DB::table('transactions')
                ->whereNull('user_id')
                ->update([
                    'user_id' => DB::raw(
                        '(select wallets.user_id from wallets where wallets.id = transactions.wallet_id)'
                    ),
                ]);
        }

        // Isi ulang savings_goals.user_id dari wishlist, lalu dari wallet deposit-nya.
        if (Schema::hasColumn('savings_goals', 'user_id')) {
            DB::table('savings_goals')
                ->whereNull('user_id')
                ->update([
                    'user_id' => DB::raw(
                        '(select wishlists.user_id from wishlists'
                        . ' where wishlists.savings_goal_id = savings_goals.id limit 1)'
                    ),
                ]);

            DB::table('savings_goals')
                ->whereNull('user_id')
                ->update([
                    'user_id' => DB::raw(
                        '(select wallets.user_id from savings_deposits'
                        . ' join wallets on wallets.id = savings_deposits.wallet_id'
                        . ' where savings_deposits.savings_goal_id = savings_goals.id limit 1)'
                    ),
                ]);
        }

        foreach (self::COLUMNS as $table => $column) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($column) {
                $blueprint->foreign($column)->references('id')->on('users');
            });
        }
    }

    private function dropForeignKeysOn(string $table, string $column): void
    {
        foreach (Schema::getForeignKeys($table) as $foreignKey) {
            if (in_array($column, $foreignKey['columns'], true)) {
                Schema::table($table, function (Blueprint $blueprint) use ($foreignKey) {
                    $blueprint->dropForeign($foreignKey['name']);
                });
            }
        }
    }

    private function dropIndexesOn(string $table, string $column): void
    {
        foreach (Schema::getIndexes($table) as $index) {
            if ($index['primary']) {
                continue;
            }

            if (in_array($column, $index['columns'], true)) {
                Schema::table($table, function (Blueprint $blueprint) use ($index) {
                    $blueprint->dropIndex($index['name']);
                });
            }
        }
    }
};