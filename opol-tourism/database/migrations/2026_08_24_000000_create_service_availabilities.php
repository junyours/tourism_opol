<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Availability keyed by the specific SERVICE, not the provider's whole
// account — a provider offering both a transportation service and an
// accommodation service shouldn't have blocking one affect the other
// at all, and a room's availability model (whole days) is genuinely
// different from a vehicle's (morning/afternoon halves).
//
// Kept as its own table rather than extending the existing
// `availabilities` table (which the guide system already depends on)
// for two reasons: it avoids touching guide behavior at all, and it
// sidesteps a real MySQL limitation — a single composite unique index
// mixing a nullable user_id and a nullable service_id doesn't reliably
// enforce uniqueness, since MySQL treats each NULL as distinct from
// every other NULL in a unique index.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_availabilities', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('service_id');
            $table->date('date');
            // NULL/'full_day' = accommodation's whole-day model, or a
            // transportation provider explicitly blocking the entire
            // day at once. 'morning'/'afternoon' = transportation's
            // half-day granularity.
            $table->enum('period', ['morning', 'afternoon', 'full_day'])->nullable();
            $table->enum('status', ['available', 'blocked'])->default('blocked');
            $table->timestamps();

            $table->foreign('service_id')->references('id')->on('services')->cascadeOnDelete();
            // Single composite unique index — safe here since service_id
            // is never null for rows in this table (unlike the mixed
            // scenario in `availabilities` that caused the actual bug).
            $table->unique(['service_id', 'date', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_availabilities');
    }
};