<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            Schema::hasTable('email_verification_otps') &&
            ! Schema::hasColumn('email_verification_otps', 'type')
        ) {
            Schema::table('email_verification_otps', function (Blueprint $table) {
                $table->string('type')->default('email_verification');
            });
        }
    }

    public function down(): void
    {
        if (
            Schema::hasTable('email_verification_otps') &&
            Schema::hasColumn('email_verification_otps', 'type')
        ) {
            Schema::table('email_verification_otps', function (Blueprint $table) {
                $table->dropColumn('type');
            });
        }
    }
};
