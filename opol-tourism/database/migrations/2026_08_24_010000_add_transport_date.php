<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Only meaningful for a combined booking (accommodation + transportation
// together) — the transport trip doesn't have to happen on check-in day,
// so this lets it be a genuinely different date within the stay.
// Nullable and defaults to booking_date (check-in) when not explicitly
// set, so nothing changes for bookings that don't need this at all.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tour_guide_bookings', function (Blueprint $table) {
            $table->date('transport_date')->nullable()->after('end_date');
        });
    }

    public function down(): void
    {
        Schema::table('tour_guide_bookings', function (Blueprint $table) {
            $table->dropColumn('transport_date');
        });
    }
};