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
                if (! Schema::hasColumn('wishlists', 'in_savings')) {
                    $table->boolean('in_savings')->default(false)->after('status');
                }

                if (! Schema::hasColumn('wishlists', 'notify_when_sufficient')) {
                    $table->boolean('notify_when_sufficient')->default(false)->after('in_savings');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('wishlists')) {
            Schema::table('wishlists', function (Blueprint $table) {
                if (Schema::hasColumn('wishlists', 'notify_when_sufficient')) {
                    $table->dropColumn('notify_when_sufficient');
                }

                if (Schema::hasColumn('wishlists', 'in_savings')) {
                    $table->dropColumn('in_savings');
                }
            });
        }
    }
};
