<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tour_guide_bookings', function (Blueprint $table) {
            // Stores the per-day attraction breakdown for a multi-day
            // 'custom' booking, e.g.:
            // [
            //   {"date": "2026-10-01", "spot_ids": ["uuid1", "uuid2"]},
            //   {"date": "2026-10-02", "spot_ids": ["uuid3"]}
            // ]
            // spot_ids (already on this table) still holds the flat,
            // deduplicated union of every attraction across all days —
            // kept for any existing code that reads it directly (e.g.
            // spot-count displays) — but only this new 'itinerary'
            // column can answer "which attractions on which day",
            // which nothing on this table could represent before.
            // Nullable since package/service_only bookings never use it.
            $table->json('itinerary')->nullable()->after('spot_ids');
        });
    }

    public function down(): void
    {
        Schema::table('tour_guide_bookings', function (Blueprint $table) {
            $table->dropColumn('itinerary');
        });
    }
};