<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_service_statuses', function (Blueprint $table) {
            // Only meaningful for a transportation service attached to a
            // custom booking — a departure time, not just a date. The
            // existing service_date column (added in the previous
            // migration) has nowhere to hold this; a date alone doesn't
            // say what time the ride actually happens.
            $table->string('service_time', 5)->nullable()->after('service_date');
        });
    }

    public function down(): void
    {
        Schema::table('booking_service_statuses', function (Blueprint $table) {
            $table->dropColumn('service_time');
        });
    }
};