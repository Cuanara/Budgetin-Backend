<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_delivery_attempts', function (Blueprint $table) {
            $table->id();

            $table->foreignUuid('notification_delivery_id')
                ->constrained('notification_deliveries')
                ->cascadeOnDelete();

            $table->unsignedSmallInteger('attempt_number');
            $table->string('status');

            $table->timestamp('attempted_at');
            $table->text('error_message')->nullable();
            $table->json('response')->nullable();

            $table->timestamps();

            $table->unique(
                ['notification_delivery_id', 'attempt_number'],
                'notification_delivery_attempt_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_delivery_attempts');
    }
};
