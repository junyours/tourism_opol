<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            // Exceeding-per-hour rate for tour guides — charged for custom
            // tour hours beyond the first 5. Nullable so non-guide accounts
            // (tourist, admin, barangay_staff) simply leave this unset;
            // the application layer (UserController, TouristBookingApiController)
            // already treats a missing/null value as defaulting to ₱50.
            $table->decimal('guide_rate', 10, 2)->nullable()->after('bio');
        });
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn('guide_rate');
        });
    }
};