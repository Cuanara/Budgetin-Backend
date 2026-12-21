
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
        if (Schema::hasColumn('savings_goals', 'target_date')) {
            Schema::table('savings_goals', function (Blueprint $table) {
                $table->dropColumn('target_date');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('savings_goals', 'target_date')) {
            Schema::table('savings_goals', function (Blueprint $table) {
                $table->date('target_date')->nullable();
            });
        }
    }
};
