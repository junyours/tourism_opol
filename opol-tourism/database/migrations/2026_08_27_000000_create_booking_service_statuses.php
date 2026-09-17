<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A combined service_only booking can include services from DIFFERENT
// providers (transport from Provider A, accommodation from Provider B).
// The booking's own single `status` column has no way to represent
// "transport approved, accommodation rejected" — whichever provider
// acted last would silently overwrite the other's decision. This table
// gives each service within a booking its own independent status and
// rejection reason; the booking's overall status is then DERIVED from
// all of them together (see ServiceOnlyBookingController's
// recomputeOverallStatus()).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_service_statuses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('booking_id');
            $table->uuid('service_id');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->foreign('booking_id')->references('id')->on('tour_guide_bookings')->onDelete('cascade');
            $table->foreign('service_id')->references('id')->on('services')->onDelete('cascade');

            // One status row per service per booking.
            $table->unique(['booking_id', 'service_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_service_statuses');
    }
};