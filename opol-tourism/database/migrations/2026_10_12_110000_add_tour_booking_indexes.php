<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // [table, columns, index name]
    private array $indexes = [
        // Admin bookings list: filter by archived/status, newest first
        ['tour_guide_bookings',        ['is_archived', 'status', 'created_at'],   'tgb_archived_status_created_idx'],
        // Guide earnings / salary: a guide's completed tours by date
        ['tour_guide_bookings',        ['tour_guide_id', 'status', 'booking_date'], 'tgb_guide_status_date_idx'],
        // Per-booking service rows (custom + service_only)
        ['booking_service_statuses',   ['booking_id', 'status'],                  'bss_booking_status_idx'],
        // Payment Issues pill / list
        ['pending_payments',           ['status'],                                'pp_status_idx'],
        // Guide average rating
        ['tour_guide_ratings',         ['booking_id'],                            'tgr_booking_idx'],
    ];

    public function up(): void
    {
        foreach ($this->indexes as [$table, $cols, $name]) {
            if (!Schema::hasTable($table)) continue;
            foreach ($cols as $c) {
                if (!Schema::hasColumn($table, $c)) continue 2;
            }
            if (Schema::hasIndex($table, $cols)) continue;
            Schema::table($table, fn (Blueprint $t) => $t->index($cols, $name));
        }
    }

    public function down(): void
    {
        foreach ($this->indexes as [$table, $cols, $name]) {
            if (!Schema::hasTable($table)) continue;
            if (Schema::hasIndex($table, $name)) {
                Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
            }
        }
    }
};