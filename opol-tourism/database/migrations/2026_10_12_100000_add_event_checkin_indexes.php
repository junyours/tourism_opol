<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('event_check_ins')) return;

        // Event page: list check-ins newest first, plus origin/sex/country counts.
        if (!Schema::hasIndex('event_check_ins', ['event_id', 'checked_in_at'])) {
            Schema::table('event_check_ins', fn (Blueprint $t) => $t->index(['event_id', 'checked_in_at'], 'eci_event_checked_idx'));
        }
        if (!Schema::hasIndex('event_check_ins', ['event_id', 'origin'])) {
            Schema::table('event_check_ins', fn (Blueprint $t) => $t->index(['event_id', 'origin'], 'eci_event_origin_idx'));
        }
        // Events list filters/sorting.
        if (Schema::hasTable('events') && !Schema::hasIndex('events', ['is_archived', 'start_date'])) {
            Schema::table('events', fn (Blueprint $t) => $t->index(['is_archived', 'start_date'], 'events_archived_start_idx'));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('event_check_ins')) {
            Schema::table('event_check_ins', function (Blueprint $t) {
                $t->dropIndex('eci_event_checked_idx');
                $t->dropIndex('eci_event_origin_idx');
            });
        }
        if (Schema::hasTable('events')) {
            Schema::table('events', fn (Blueprint $t) => $t->dropIndex('events_archived_start_idx'));
        }
    }
};