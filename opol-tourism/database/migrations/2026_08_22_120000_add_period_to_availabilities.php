<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Adds time-of-day granularity to availability blocking — previously
// date-only (a provider was either available or unavailable for an
// entire day, with no way to distinguish morning from afternoon).
// Transportation specifically needs this: a driver might be free in
// the afternoon even if booked all morning.
//
// Nullable and backward compatible: an existing row with period = NULL
// continues to mean "the whole day," exactly as it always has —
// nothing about non-transportation services' behavior changes at all.
// Only rows that explicitly set period to 'morning' or 'afternoon'
// block just that half of the day.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('availabilities', function (Blueprint $table) {
            $table->enum('period', ['morning', 'afternoon', 'full_day'])
                ->nullable()
                ->after('date');
        });
    }

    public function down(): void
    {
        Schema::table('availabilities', function (Blueprint $table) {
            $table->dropColumn('period');
        });
    }
};