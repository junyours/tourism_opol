<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // When the tour guide was last asked to respond to a custom tour.
    // The guide's 12-hour response window is measured from this — NOT
    // from created_at — because it restarts whenever the request goes
    // back to a guide (resubmitted, or the tourist picks another guide).
    // Null falls back to created_at, so existing bookings keep working.
    public function up(): void
    {
        Schema::table('tour_guide_bookings', function (Blueprint $table) {
            $table->timestamp('guide_requested_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tour_guide_bookings', function (Blueprint $table) {
            $table->dropColumn('guide_requested_at');
        });
    }
};