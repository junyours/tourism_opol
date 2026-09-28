<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Generic key-value settings table — this is the first
        // admin-configurable app setting (the custom tour's per-day
        // itinerary rate), so a single reusable table is built now
        // rather than a one-off column/table just for this value,
        // since future settings can reuse the same table.
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};