<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            Schema::hasTable('transactions')
            && ! Schema::hasIndex('transactions', 'idx_transactions_wallet_date')
        ) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->index(['wallet_id', 'transaction_date'], 'idx_transactions_wallet_date');
            });
        }

        if (
            Schema::hasTable('savings_deposits')
            && ! Schema::hasIndex('savings_deposits', 'idx_savings_deposits_wallet_date')
        ) {
            Schema::table('savings_deposits', function (Blueprint $table) {
                $table->index(['wallet_id', 'deposit_date'], 'idx_savings_deposits_wallet_date');
            });
        }
    }

    public function down(): void
    {
        if (
            Schema::hasTable('transactions')
            && Schema::hasIndex('transactions', 'idx_transactions_wallet_date')
        ) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->dropIndex('idx_transactions_wallet_date');
            });
        }

        if (
            Schema::hasTable('savings_deposits')
            && Schema::hasIndex('savings_deposits', 'idx_savings_deposits_wallet_date')
        ) {
            Schema::table('savings_deposits', function (Blueprint $table) {
                $table->dropIndex('idx_savings_deposits_wallet_date');
            });
        }
    }
};
