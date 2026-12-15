<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->enum('source', ['budget', 'savings'])
                ->default('budget')
                ->after('type');

            $table->foreignUuid('savings_goal_id')
                ->nullable()
                ->after('category_id')
                ->constarined('savings_goals')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
           $table->dropForeign(['savings_goal_id']);
        $table->dropColumn(['source', 'savings_goal_id']);
        });
    }
};
