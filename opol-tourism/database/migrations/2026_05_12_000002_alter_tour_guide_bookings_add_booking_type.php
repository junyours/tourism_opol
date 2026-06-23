<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tour_guide_bookings', function (Blueprint $table) {
            // What type of booking this is
            $table->enum('booking_type', ['package', 'custom', 'service_only'])
                  ->default('custom')
                  ->after('id');

            // For package bookings → references packages table
            $table->char('package_id', 36)->nullable()->after('booking_type');

            // For service_only bookings → references a single service
            $table->char('service_id', 36)->nullable()->after('package_id');

            // For custom bookings → JSON array of 1–3 tourist_attraction IDs
            $table->json('spot_ids')->nullable()->after('service_id');

            // For multi-day package bookings
            $table->date('end_date')->nullable()->after('booking_date');

            $table->foreign('package_id')
                  ->references('id')->on('packages')
                  ->nullOnDelete();

            $table->foreign('service_id')
                  ->references('id')->on('services')
                  ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tour_guide_bookings', function (Blueprint $table) {
            $table->dropForeign(['package_id']);
            $table->dropForeign(['service_id']);
            $table->dropColumn(['booking_type', 'package_id', 'service_id', 'spot_ids', 'end_date']);

            // Restore spot_id
            $table->char('spot_id', 36)->nullable();
            $table->foreign('spot_id')
                  ->references('id')->on('tourist_attractions')
                  ->nullOnDelete();
        });
    }
};