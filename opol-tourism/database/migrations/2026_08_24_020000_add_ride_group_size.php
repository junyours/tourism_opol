<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Only meaningful for a combined booking (accommodation + transportation
// together) — group_size continues to mean "how many are staying,"
// checked against accommodation's capacity exactly as before. This new
// column is "how many are riding," checked against transportation's
// capacity separately — a group of 4 staying together with only 2
// needing the ride shouldn't be forced into a single shared number
// capped by whichever service is more restrictive.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tour_guide_bookings', function (Blueprint $table) {
            $table->unsignedInteger('ride_group_size')->nullable()->after('group_size');
        });
    }

    public function down(): void
    {
        Schema::table('tour_guide_bookings', function (Blueprint $table) {
            $table->dropColumn('ride_group_size');
        });
    }
};