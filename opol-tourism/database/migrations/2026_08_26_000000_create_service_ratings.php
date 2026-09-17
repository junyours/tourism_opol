<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Separate from tour_guide_ratings (which is hasOne — one rating per
// booking, built for rating a single guide). A service_only booking can
// have multiple services (e.g. transportation + accommodation combined),
// and each needs its own independent rating — a genuine one-to-many
// relationship the existing table has no way to express.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_ratings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('booking_id');
            $table->uuid('service_id');
            $table->uuid('tourist_id');
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            // Same anonymity feature as tour_guide_ratings — applies to
            // the whole submission (all services in one booking rated
            // in one sitting), not per-service, since asking the
            // tourist to choose anonymity separately for each service
            // in the same booking would be redundant friction.
            $table->boolean('is_anonymous')->default(false);
            $table->string('anonymous_name')->nullable();
            $table->timestamps();

            $table->foreign('booking_id')->references('id')->on('tour_guide_bookings')->onDelete('cascade');
            $table->foreign('service_id')->references('id')->on('services')->onDelete('cascade');
            // No DB-level FK on tourist_id — users.id apparently has a
            // different column definition/collation than the other
            // UUID-keyed tables (booking_id/service_id above both
            // succeeded fine against their own tables). Not load-bearing
            // for correctness anyway: tourist_id is always set directly
            // from the authenticated user's own id server-side
            // ($request->user()->id), never client-supplied.

            // One rating per service per booking — a tourist can't rate
            // the same service twice for the same booking.
            $table->unique(['booking_id', 'service_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_ratings');
    }
};