<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tour_guide_bookings', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('(UUID())'));

            // ── Who ───────────────────────────────────────────
            $table->uuid('tourist_id')->nullable();
            $table->uuid('tour_guide_id')->nullable();

            // ── Where ─────────────────────────────────────────
            $table->uuid('spot_id')->nullable();

            // ── When ──────────────────────────────────────────
            $table->date('booking_date');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();

            // ── Details ───────────────────────────────────────
            $table->text('meeting_point')->nullable();
            $table->integer('group_size')->default(1);
            $table->text('notes')->nullable();

            // ── Add-on services (locked at booking time) ──────
            // Stored as: [{id, name, price_at_booking}]
            $table->json('services')->nullable();

            // ── Pricing ───────────────────────────────────────
            // guide_rate = guide's rate per person at time of booking
            // total_price = (guide_rate × group_size) + sum of services
            $table->decimal('guide_rate', 10, 2)->nullable();
            $table->decimal('total_price', 10, 2)->nullable();

            // ── Status ────────────────────────────────────────
            // pending → accepted → completed
            // pending → rejected (with reason)
            $table->string('status')->default('pending');
            $table->text('rejection_reason')->nullable();

            $table->timestamps();

            // ── Foreign Keys ──────────────────────────────────
            $table->foreign('tourist_id')
                  ->references('id')->on('profiles')
                  ->nullOnDelete();

            $table->foreign('tour_guide_id')
                  ->references('id')->on('profiles')
                  ->nullOnDelete();

            $table->foreign('spot_id')
                  ->references('id')->on('tourist_attractions')
                  ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tour_guide_bookings');
    }
};