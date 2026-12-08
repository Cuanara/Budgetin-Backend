<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('budgets')) {
            Schema::table('budgets', function (Blueprint $table) {
                if (! Schema::hasColumn('budgets', 'rollover_notified_at')) {
                    $table->timestamp('rollover_notified_at')->nullable()->after('rollover_amount');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('budgets')) {
            Schema::table('budgets', function (Blueprint $table) {
                if (Schema::hasColumn('budgets', 'rollover_notified_at')) {
                    $table->dropColumn('rollover_notified_at');
                }
            });
        }
    }
};
