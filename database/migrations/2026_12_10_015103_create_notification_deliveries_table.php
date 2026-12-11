<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('notification_deliveries')) {
            Schema::create('notification_deliveries', function (Blueprint $table) {
                $table->uuid('id')->primary();

                $table->uuid('notification_id');

                $table->foreignUuid('user_device_token_id')
                    ->nullable()
                    ->constrained('user_device_tokens');

                $table->string('notification_type');

                $table->string('status')->default('pending');

                $table->unsignedSmallInteger('attempts')->default(0);
                $table->unsignedSmallInteger('max_attempts')->default(3);
                $table->timestamp('next_retry_at')->nullable();

                $table->timestamp('sent_at')->nullable();
                $table->text('last_error')->nullable();
                $table->json('last_response')->nullable();

                $table->timestamps();
                $table->softDeletes();

                $table->unique(
                    ['notification_id', 'user_device_token_id'],
                    'notification_delivery_unique'
                );

                $table->index(['status', 'next_retry_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_deliveries');
    }
};
