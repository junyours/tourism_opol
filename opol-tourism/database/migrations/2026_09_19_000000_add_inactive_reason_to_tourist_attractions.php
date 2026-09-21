<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Required whenever an admin marks a spot inactive — lets tourists
        // and admins alike see WHY (e.g. "Under maintenance"), and lets any
        // package containing this spot show the same reason as why it's
        // currently unavailable, rather than a bare "not available" with
        // no explanation. Cleared automatically the moment the spot is
        // reactivated (see AdminSpotsController::update()).
        Schema::table('tourist_attractions', function (Blueprint $table) {
            $table->text('inactive_reason')->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('tourist_attractions', function (Blueprint $table) {
            $table->dropColumn('inactive_reason');
        });
    }
};