<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lets the provider's "Needs Action" filter distinguish a
        // service that was just resubmitted (updated details, needs a
        // fresh look) from a brand-new service that's never been
        // reviewed at all — both currently land on 'pending' status,
        // which alone can't tell them apart. Set true by
        // ServiceOnlyBookingController::resubmitService(), reset back
        // to false the moment the provider approves or rejects it
        // again in ProviderApiController::updateBookingStatus() — at
        // that point they've already seen and acted on the update, so
        // it no longer needs to stand out.
        Schema::table('booking_service_statuses', function (Blueprint $table) {
            $table->boolean('was_resubmitted')->default(false)->after('rejection_reason');
        });
    }

    public function down(): void
    {
        Schema::table('booking_service_statuses', function (Blueprint $table) {
            $table->dropColumn('was_resubmitted');
        });
    }
};