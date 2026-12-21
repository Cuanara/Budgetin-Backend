<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {

        $addType = ! Schema::hasColumn('notifications', 'type');
        $addNotifiableType = ! Schema::hasColumn('notifications', 'notifiable_type');
        $addNotifiableId = ! Schema::hasColumn('notifications', 'notifiable_id');
        $addReadAt = ! Schema::hasColumn('notifications', 'read_at');

        Schema::table('notifications', function (Blueprint $table) use (
            $addType,
            $addNotifiableType,
            $addNotifiableId,
            $addReadAt
        ) {
            if ($addType) {
                $table->string('type')->nullable()->after('id');
            }

            if ($addNotifiableType) {
                $table->string('notifiable_type')->nullable();
            }

            if ($addNotifiableId) {
                $table->uuid('notifiable_id')->nullable();
            }

            if ($addNotifiableType || $addNotifiableId) {
                $table->index([
                    'notifiable_type',
                    'notifiable_id',
                ]);
            }

            if ($addReadAt) {
                $table->timestamp('read_at')->nullable();
            }
        });

        // Mengisi type untuk data notifikasi lama.
        DB::table('notifications')
            ->whereNull('type')
            ->update(['type' => 'legacy']);

        // Menghubungkan notifikasi lama dengan User.
        if (Schema::hasColumn('notifications', 'user_id')) {
            $userMorphClass = (new User())->getMorphClass();

            DB::table('notifications')
                ->whereNull('notifiable_type')
                ->whereNotNull('user_id')
                ->update([
                    'notifiable_type' => $userMorphClass,
                ]);

            DB::table('notifications')
                ->whereNull('notifiable_id')
                ->whereNotNull('user_id')
                ->update([
                    'notifiable_id' => DB::raw('user_id'),
                ]);
        }

        // Memindahkan status dibaca ke read_at.
        if (Schema::hasColumn('notifications', 'is_read')) {
            DB::table('notifications')
                ->where('is_read', true)
                ->whereNull('read_at')
                ->update([
                    'read_at' => DB::raw(
                        'COALESCE(updated_at, created_at, CURRENT_TIMESTAMP)'
                    ),
                ]);
        }

        // Pastikan kolom wajib Laravel sudah terisi.
        $hasIncompleteData = DB::table('notifications')
            ->where(function ($query) {
                $query->whereNull('type')
                    ->orWhereNull('notifiable_type')
                    ->orWhereNull('notifiable_id');
            })
            ->exists();

        if ($hasIncompleteData) {
            throw new RuntimeException(
                'Data notifikasi lama belum memiliki informasi notifiable yang lengkap.'
            );
        }

        // Kolom lama dipertahankan, tetapi dibuat nullable.
        if (Schema::hasColumn('notifications', 'user_id')) {
            Schema::table('notifications', function (Blueprint $table) {
                $table->dropForeign('notifications_user_id_foreign');
            });

            Schema::table('notifications', function (Blueprint $table) {
                $table->uuid('user_id')->nullable()->change();
                $table->string('title')->nullable()->change();
                $table->string('message')->nullable()->change();
            });

            Schema::table('notifications', function (Blueprint $table) {
                $table->foreign('user_id', 'notifications_user_id_foreign')
                    ->references('id')
                    ->on('users');
            });
        }

        // Mengubah kolom Laravel menjadi NOT NULL.
        Schema::table('notifications', function (Blueprint $table) {
            $table->string('type')->nullable(false)->change();
            $table->string('notifiable_type')->nullable(false)->change();
            $table->uuid('notifiable_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('notifications', 'user_id')) {
            return;
        }

        // Jangan rollback jika sudah ada notifikasi baru
        // yang dibuat menggunakan format Laravel.
        $hasNewNotifications = DB::table('notifications')
            ->whereNull('user_id')
            ->orWhereNull('title')
            ->orWhereNull('message')
            ->exists();

        if ($hasNewNotifications) {
            throw new RuntimeException(
                'Rollback dibatalkan karena terdapat notifikasi baru yang menggunakan format Laravel.'
            );
        }

        DB::table('notifications')
            ->whereNotNull('read_at')
            ->update(['is_read' => true]);

        Schema::table('notifications', function (Blueprint $table) {
            $table->dropForeign('notifications_user_id_foreign');
        });

        Schema::table('notifications', function (Blueprint $table) {
            $table->uuid('user_id')->nullable(false)->change();
            $table->string('title')->nullable(false)->change();
            $table->string('message')->nullable(false)->change();
        });

        Schema::table('notifications', function (Blueprint $table) {
            $table->foreign('user_id', 'notifications_user_id_foreign')
                ->references('id')
                ->on('users');

            $table->dropMorphs('notifiable');
            $table->dropColumn(['type', 'read_at']);
        });
    }
};