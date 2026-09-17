<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Transportation services need genuinely different pricing math than
// everything else: a starting fare plus a per-kilometer rate, computed
// against a real route distance — not a fixed price_min/price_max
// range like every other service type uses. Both nullable and
// deliberately separate from price_min/price_max rather than
// overloading those existing columns with a second meaning — only
// transportation services (category_id = 24, confirmed against the
// real categories table) will ever have these set; everything else
// stays null and continues using price_min/price_max exactly as
// before, completely unaffected by this change.
//
// max_passengers is a hard cap, not a base-plus-excess-rate tier — a
// group larger than this simply cannot book this service at all,
// rather than being charged extra per additional person.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->decimal('base_fare', 10, 2)->nullable();
            $table->decimal('price_per_km', 10, 2)->nullable();
            $table->unsignedInteger('max_passengers')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn(['base_fare', 'price_per_km', 'max_passengers']);
        });
    }
};