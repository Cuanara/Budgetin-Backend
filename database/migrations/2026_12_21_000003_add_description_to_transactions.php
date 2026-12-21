<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('transactions', 'description')) {
            Schema::table('transactions', fn (Blueprint $t) => $t->text('description')->nullable()->after('amount'));

            // Selama ini judul tersimpan di notes, jadi disalin ke description
            DB::table('transactions')->whereNotNull('notes')->update(['description' => DB::raw('notes')]);
        }
    }

    public function down(): void
    {
        Schema::table('transactions', fn (Blueprint $t) => $t->dropColumn('description'));
    }
};
