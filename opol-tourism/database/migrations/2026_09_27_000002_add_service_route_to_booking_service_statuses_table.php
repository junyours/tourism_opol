<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_service_statuses', function (Blueprint $table) {
            // A transport service's real cost depends on a picked
            // route's distance (base_fare + price_per_km × distance),
            // same as service_only. Per-service (not on the booking
            // itself, unlike service_only's single meeting_point
            // column) since a custom booking can span multiple days
            // and reasonably have more than one transport service, each
            // needing its own separate route.
            $table->decimal('service_distance_km', 8, 2)->nullable()->after('service_time');
            // The actual route JSON (pickup/destination coordinates,
            // distance, duration) — same reuse pattern
            // ServiceOnlyBookingController already documents for its
            // own meeting_point column, just scoped per-service here.
            $table->text('service_meeting_point')->nullable()->after('service_distance_km');
        });
    }

    public function down(): void
    {
        Schema::table('booking_service_statuses', function (Blueprint $table) {
            $table->dropColumn(['service_distance_km', 'service_meeting_point']);
        });
    }
};