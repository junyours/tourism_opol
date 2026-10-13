<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Speeds up the dashboards, check-in lists, reviews and the daily booking limit.
// Safe to run: it skips any index that already exists or any table/column that is missing.
return new class extends Migration
{
    private function add(string $table, array $cols, string $name): void
    {
        if (!Schema::hasTable($table)) return;
        foreach ($cols as $c) {
            if (!Schema::hasColumn($table, $c)) return;
        }
        $exists = DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$name]);
        if (!empty($exists)) return;

        $list = implode('`,`', $cols);
        DB::statement("ALTER TABLE `{$table}` ADD INDEX `{$name}` (`{$list}`)");
    }

    public function up(): void
    {
        $this->add('visit_history', ['visited_at'],                                 'idx_vh_visited_at');
        $this->add('visit_history', ['tourist_spot_id', 'visited_at'],              'idx_vh_spot_visited');
        $this->add('visit_history', ['scanned_by', 'tourist_spot_id', 'visited_at'], 'idx_vh_scan_spot_visited');
        $this->add('visit_history', ['tourist_id'],                                 'idx_vh_tourist');
        $this->add('visit_history', ['origin'],                                     'idx_vh_origin');

        $this->add('reviews', ['tourist_spot_id', 'is_archived', 'is_visible'],     'idx_reviews_spot_flags');
        $this->add('tourist_attractions', ['barangay_id', 'is_archived'],           'idx_ta_barangay_arch');

        $this->add('services', ['barangay_id', 'is_archived'],                      'idx_services_barangay_arch');
        $this->add('products', ['barangay_id', 'is_archived'],                      'idx_products_barangay_arch');

        $this->add('tour_guide_bookings', ['tourist_id', 'booking_type', 'created_at'], 'idx_tgb_tourist_type_created');
        $this->add('tour_guide_bookings', ['booking_date'],                         'idx_tgb_booking_date');
        $this->add('notifications', ['user_id', 'is_read', 'created_at'],           'idx_notif_user_read');
    }

    public function down(): void
    {
        foreach ([
            'visit_history' => ['idx_vh_visited_at', 'idx_vh_spot_visited', 'idx_vh_scan_spot_visited', 'idx_vh_tourist', 'idx_vh_origin'],
            'reviews' => ['idx_reviews_spot_flags'],
            'tourist_attractions' => ['idx_ta_barangay_arch'],
            'services' => ['idx_services_barangay_arch'],
            'products' => ['idx_products_barangay_arch'],
            'tour_guide_bookings' => ['idx_tgb_tourist_type_created', 'idx_tgb_booking_date'],
            'notifications' => ['idx_notif_user_read'],
        ] as $table => $names) {
            if (!Schema::hasTable($table)) continue;
            foreach ($names as $n) {
                if (!empty(DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$n]))) {
                    DB::statement("ALTER TABLE `{$table}` DROP INDEX `{$n}`");
                }
            }
        }
    }
};