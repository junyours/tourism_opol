<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 2026_10_13_100000 added notifications_user_read_idx, but an earlier
    // performance migration already created idx_notif_user_read. If both
    // cover the same columns in the same order, drop the newer duplicate.
    public function up(): void
    {
        if (!Schema::hasTable('notifications')) return;

        $cols = [];
        foreach (Schema::getIndexes('notifications') as $idx) {
            $cols[$idx['name']] = $idx['columns'];
        }

        if (isset($cols['idx_notif_user_read'], $cols['notifications_user_read_idx'])
            && $cols['idx_notif_user_read'] === $cols['notifications_user_read_idx']) {
            Schema::table('notifications', function ($t) {
                $t->dropIndex('notifications_user_read_idx');
            });
        }
    }

    public function down(): void
    {
        // Nothing to restore - the older identical index still does the job.
    }
};