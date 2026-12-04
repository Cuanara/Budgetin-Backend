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
                if (! Schema::hasColumn('budgets', 'rollover_processed_at')) {
                    $table->timestamp('rollover_processed_at')->nullable()->after('total_income');
                }

                if (! Schema::hasColumn('budgets', 'rollover_target')) {
                    $table->string('rollover_target', 50)->nullable()->after('rollover_processed_at');
                }

                if (! Schema::hasColumn('budgets', 'rollover_amount')) {
                    $table->decimal('rollover_amount', 15, 2)->default(0)->after('rollover_target');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('budgets')) {
            Schema::table('budgets', function (Blueprint $table) {
                $columns = array_filter([
                    Schema::hasColumn('budgets', 'rollover_processed_at') ? 'rollover_processed_at' : null,
                    Schema::hasColumn('budgets', 'rollover_target') ? 'rollover_target' : null,
                    Schema::hasColumn('budgets', 'rollover_amount') ? 'rollover_amount' : null,
                ]);

                if ($columns !== []) {
                    $table->dropColumn($columns);
                }
            });
        }
    }
};
