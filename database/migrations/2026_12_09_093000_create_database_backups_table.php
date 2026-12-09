<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('database_backups')) {
            Schema::create('database_backups', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->timestamp('backup_at');
                $table->enum('status', ['running', 'success', 'failed'])->default('running');
                $table->string('file_name', 255)->nullable();
                $table->string('file_path', 500)->nullable();
                $table->unsignedBigInteger('file_size')->default(0);
                $table->text('error_message')->nullable();
                $table->softDeletes();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('database_backups');
    }
};
