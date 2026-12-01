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
                if (! Schema::hasColumn('wishlists', 'paused_remaining_days')) {
                    $table->unsignedInteger('paused_remaining_days')->nullable()->after('delay_days');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('wishlists')) {
            Schema::table('wishlists', function (Blueprint $table) {
                if (Schema::hasColumn('wishlists', 'paused_remaining_days')) {
                    $table->dropColumn('paused_remaining_days');
                }
            });
        }
    }
};

