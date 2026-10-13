<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('notifications')) return;

        Schema::table('notifications', function (Blueprint $t) {
            // unread-count + mark-all-read: WHERE user_id = ? AND read_at IS NULL
            if (!Schema::hasIndex('notifications', 'notifications_user_read_idx')) {
                $t->index(['user_id', 'read_at'], 'notifications_user_read_idx');
            }
            // list: WHERE user_id = ? ORDER BY created_at DESC, id DESC
            if (!Schema::hasIndex('notifications', 'notifications_user_created_idx')) {
                $t->index(['user_id', 'created_at', 'id'], 'notifications_user_created_idx');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('notifications')) return;

        Schema::table('notifications', function (Blueprint $t) {
            if (Schema::hasIndex('notifications', 'notifications_user_read_idx')) {
                $t->dropIndex('notifications_user_read_idx');
            }
            if (Schema::hasIndex('notifications', 'notifications_user_created_idx')) {
                $t->dropIndex('notifications_user_created_idx');
            }
        });
    }
};