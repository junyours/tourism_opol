<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            if (!Schema::hasColumn('reviews', 'visit_id')) {
                // Nullable so existing reviews created before this change
                // remain valid without a visit link — uniqueness for
                // those older rows still effectively falls back to "one
                // per spot" behavior, but every NEW review going forward
                // is tied to the specific visit that earned it, letting a
                // tourist who visits (and completes) the same spot on
                // separate days leave a separate review each time —
                // matching how tour_guide_ratings is tied to booking_id.
                $table->char('visit_id', 36)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            if (Schema::hasColumn('reviews', 'visit_id')) {
                $table->dropColumn('visit_id');
            }
        });
    }
};