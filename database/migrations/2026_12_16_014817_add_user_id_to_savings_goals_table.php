<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
         if (! Schema::hasTable('savings_goals')) {
            return;
        }

        if (Schema::hasColumn('savings_goals', 'user_id')) {
            return;
        }

        Schema::table('savings_goals', function (Blueprint $table) {
            $table->uuid('user_id')->nullable()->after('id');
            $table->foreign('user_id')
                ->references('id')
                ->on('users');
        });

        DB::table('savings_goals')
            ->select('id')
            ->orderBy('id')
            ->chunkById(100, function ($goals) {
                foreach ($goals as $goal) {
                    $wishlistOwners = DB::table('wishlists')
                        ->where('savings_goal_id', $goal->id)
                        ->pluck('user_id');

                    $depositOwners = DB::table('savings_deposits')
                        ->join('wallets', 'wallets.id', '=', 'savings_deposits.wallet_id')
                        ->where('savings_deposits.savings_goal_id', $goal->id)
                        ->pluck('wallets.user_id');

                    $owners = $wishlistOwners
                        ->merge($depositOwners)
                        ->filter()
                        ->unique()
                        ->values();

                    if ($owners->count() === 1) {
                        DB::table('savings_goals')
                            ->where('id', $goal->id)
                            ->update(['user_id' => $owners->first()]);
                    }
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
         if (! Schema::hasColumn('savings_goals', 'user_id')) {
            return;
        }

        Schema::table('savings_goals', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropColumn('user_id');
        });
    }
};