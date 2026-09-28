<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_service_statuses', function (Blueprint $table) {
            // Only meaningful for a service attached to a 'custom'
            // booking — service_only stores its own dates directly on
            // the parent TourGuideBooking (booking_date/end_date/
            // transport_date), since a service_only booking has at
            // most one transport + one accommodation service total.
            // A custom booking can have several unrelated services
            // added on top of its itinerary, each needing its OWN
            // date(s) independent of the trip's own day-by-day plan —
            // there was previously nowhere to persist that at all.
            $table->date('service_date')->nullable()->after('rejection_reason');
            $table->date('service_check_in')->nullable()->after('service_date');
            $table->date('service_check_out')->nullable()->after('service_check_in');
        });
    }

    public function down(): void
    {
        Schema::table('booking_service_statuses', function (Blueprint $table) {
            $table->dropColumn(['service_date', 'service_check_in', 'service_check_out']);
        });
    }
};