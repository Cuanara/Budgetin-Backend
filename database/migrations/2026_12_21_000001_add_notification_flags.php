<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('budgets', function (Blueprint $table) {
            $table->timestamp('usage_notified_at')->nullable();
        });

        Schema::table('wishlists', function (Blueprint $table) {
            $table->timestamp('sufficient_notified_at')->nullable();
            $table->date('reminder_sent_for')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('budgets', function (Blueprint $table) {
            $table->dropColumn('usage_notified_at');
        });

        Schema::table('wishlists', function (Blueprint $table) {
            $table->dropColumn(['sufficient_notified_at', 'reminder_sent_for']);
        });
    }
};