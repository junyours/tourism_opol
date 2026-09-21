<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A JSON array of block entries, each shaped like:
        //   {
        //     "id": "uuid",                                  // generated in PHP, used to remove one entry
        //     "type": "specific_date" | "recurring_weekday",
        //     "blocked_date": "2026-12-25" | null,           // only for specific_date
        //     "weekday": null | 0-6,                         // only for recurring_weekday (0=Sunday, Carbon's own convention)
        //     "reason": "string",                            // always required
        //     "created_by": "uuid" | null,
        //     "created_at": "2026-09-19T00:00:00+00:00"
        //   }
        // Kept as one JSON column rather than a separate table — consistent
        // with how this same table already stores spot_ids, images, and
        // operating_hours, and this data is always read/written as a whole
        // list scoped to one attraction, never queried or joined across
        // attractions, so a relational table added complexity (a model,
        // foreign keys, a DB-level unique constraint) without a matching
        // benefit here.
        Schema::table('tourist_attractions', function (Blueprint $table) {
            $table->json('blocked_dates')->nullable()->after('inactive_reason');
        });
    }

    public function down(): void
    {
        Schema::table('tourist_attractions', function (Blueprint $table) {
            $table->dropColumn('blocked_dates');
        });
    }
};