<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

// price_min/price_max were a static browsing-display range — fine for
// "somewhere between ₱X and ₱Y" on a catalog card, but this is a
// booking system: an actual charge needs one real, authoritative
// number, not an ambiguous range. The booking flow
// (ServiceOnlyBookingController::store()) was already effectively
// treating price_min as the real price for this exact reason —
// summing $services->sum('price_min') and ignoring price_max entirely
// — this migration just makes that the actual schema instead of an
// implicit assumption buried in application code.
//
// NOTE ordering: run this AFTER the transport-pricing migration
// (base_fare/price_per_km/max_passengers) — that one no longer
// references price_max positionally, so either order is technically
// safe, but keeping this one later matches the sequence these two
// were actually built in.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->decimal('price', 10, 2)->nullable()->after('category_id');
        });

        // Backfill: price_min already functioned as the real price
        // throughout the booking flow — this just makes it official.
        DB::statement('UPDATE services SET price = price_min WHERE price_min IS NOT NULL');

        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn(['price_min', 'price_max']);
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->decimal('price_min', 10, 2)->nullable();
            $table->decimal('price_max', 10, 2)->nullable();
        });

        DB::statement('UPDATE services SET price_min = price, price_max = price WHERE price IS NOT NULL');

        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('price');
        });
    }
};