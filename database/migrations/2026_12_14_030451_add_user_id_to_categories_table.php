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
        if (! Schema::hasTable('categories')) {
            return;
        }


        if (! Schema::hasColumn('categories', 'user_id')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->char('user_id', 36)->nullable()->after('id');
            });
        }

         $hasForeignKey = collect(Schema::getForeignKeys('categories'))
            ->contains(fn ($foreignKey) =>
                in_array('user_id', $foreignKey['columns'], true)
            );

        if (! $hasForeignKey) {
            Schema::table('categories', function (Blueprint $table) {
                $table->foreign('user_id')
                    ->references('id')
                    ->on('users');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
      //
    }
};
