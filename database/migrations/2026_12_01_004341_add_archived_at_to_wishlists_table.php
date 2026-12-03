<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wishlists', function (Blueprint $table) {
            if (! Schema::hasColumn('wishlists', 'archived_at')) {
                $table->timestamp('archived_at')->nullable()->after('status');
            }

            // Hapus blok ini kalau kolom deleted_at sudah ada di migration awal
            if (! Schema::hasColumn('wishlists', 'deleted_at')) {
                $table->softDeletes();
            }
        });
    }

    public function down(): void
    {
        Schema::table('wishlists', function (Blueprint $table) {
            if (Schema::hasColumn('wishlists', 'archived_at')) {
                $table->dropColumn('archived_at');
            }

            if (Schema::hasColumn('wishlists', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });
    }
};
