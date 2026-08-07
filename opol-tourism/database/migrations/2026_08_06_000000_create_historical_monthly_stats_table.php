<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historical_monthly_stats', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month'); // 1-12

            // Total Visitors is deliberately NOT a column here — it's
            // always computed as male_count + female_count, both in the
            // API response and in the UI (shown read-only, live-updating
            // as the admin types). Storing a separate "total" column
            // would risk it silently drifting out of sync with the two
            // numbers it's supposed to represent.
            $table->unsignedInteger('male_count')->default(0);
            $table->unsignedInteger('female_count')->default(0);

            // Origins — a small FIXED set of exactly 4 categories
            // (matching the actual values used in visit_history/companions/
            // profiles across the live system), not a dynamic/free-text
            // list. Kept as plain columns rather than a related table
            // since the set is fixed and will never grow a 5th category
            // without a deliberate schema change anyway.
            $table->unsignedInteger('opol_count')->default(0);
            $table->unsignedInteger('misamis_oriental_count')->default(0);
            $table->unsignedInteger('other_province_count')->default(0);
            $table->unsignedInteger('foreign_count')->default(0);

            $table->uuid('created_by')->nullable();
            $table->foreign('created_by')->references('id')->on('profiles')->nullOnDelete();
            $table->timestamps();

            // One entry per year+month — editing an existing period
            // updates its row rather than creating a duplicate.
            $table->unique(['year', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historical_monthly_stats');
    }
};