<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function add(string $table, array $cols, string $name): void
    {
        if (!Schema::hasTable($table)) return;
        foreach ($cols as $c) if (!Schema::hasColumn($table, $c)) return;
        if (Schema::hasIndex($table, $cols)) return;
        Schema::table($table, fn($t) => $t->index($cols, $name));
    }

    public function up(): void
    {
        // Report period filters (visited_at / booking_date ranges)
        $this->add('visit_history', ['visited_at'], 'vh_visited_at_idx');
        $this->add('visit_history', ['tourist_spot_id', 'visited_at'], 'vh_spot_visited_idx');
        $this->add('tour_guide_bookings', ['booking_date'], 'tgb_booking_date_idx');
        $this->add('tour_guide_bookings', ['status', 'booking_type', 'booking_date'], 'tgb_status_type_date_idx');
        $this->add('reviews', ['tourist_spot_id', 'is_archived', 'is_visible'], 'reviews_spot_flags_idx');
    }

    public function down(): void
    {
        foreach ([
            'visit_history' => ['vh_visited_at_idx', 'vh_spot_visited_idx'],
            'tour_guide_bookings' => ['tgb_booking_date_idx', 'tgb_status_type_date_idx'],
            'reviews' => ['reviews_spot_flags_idx'],
        ] as $table => $names) {
            if (!Schema::hasTable($table)) continue;
            foreach ($names as $n) {
                if (Schema::hasIndex($table, $n)) Schema::table($table, fn($t) => $t->dropIndex($n));
            }
        }
    }
};