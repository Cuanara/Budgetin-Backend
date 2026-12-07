<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('wishlists')) {
            Schema::table('wishlists', function (Blueprint $table) {
                if (! Schema::hasColumn('wishlists', 'category')) {
                    $table->enum('category', ['Barang', 'Non Barang'])->default('Barang')->after('item_name');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('wishlists')) {
            Schema::table('wishlists', function (Blueprint $table) {
                if (Schema::hasColumn('wishlists', 'category')) {
                    $table->dropColumn('category');
                }
            });
        }
    }
};
