<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ── Spot reviews ──
        // Uses hasColumn() checks so this migration is safe to re-run —
        // the previous attempt likely already added these two columns to
        // 'reviews' successfully before failing on 'tour_guide_ratings'
        // (MySQL DDL statements aren't transactional/rolled back on
        // failure), so re-running the plain version would have errored
        // with "Duplicate column name". No ->after(...) used either,
        // since we've now hit column-name assumptions being wrong twice
        // this session (guide_rate, and now comment/review) — safer to
        // just add these at the end of the table.
        Schema::table('reviews', function (Blueprint $table) {
            if (!Schema::hasColumn('reviews', 'is_anonymous')) {
                $table->boolean('is_anonymous')->default(false);
            }
            if (!Schema::hasColumn('reviews', 'anonymous_name')) {
                $table->string('anonymous_name')->nullable();
            }
        });

        // ── Tour guide ratings ──
        Schema::table('tour_guide_ratings', function (Blueprint $table) {
            if (!Schema::hasColumn('tour_guide_ratings', 'is_anonymous')) {
                $table->boolean('is_anonymous')->default(false);
            }
            if (!Schema::hasColumn('tour_guide_ratings', 'anonymous_name')) {
                $table->string('anonymous_name')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            if (Schema::hasColumn('reviews', 'is_anonymous')) {
                $table->dropColumn('is_anonymous');
            }
            if (Schema::hasColumn('reviews', 'anonymous_name')) {
                $table->dropColumn('anonymous_name');
            }
        });

        Schema::table('tour_guide_ratings', function (Blueprint $table) {
            if (Schema::hasColumn('tour_guide_ratings', 'is_anonymous')) {
                $table->dropColumn('is_anonymous');
            }
            if (Schema::hasColumn('tour_guide_ratings', 'anonymous_name')) {
                $table->dropColumn('anonymous_name');
            }
        });
    }
};