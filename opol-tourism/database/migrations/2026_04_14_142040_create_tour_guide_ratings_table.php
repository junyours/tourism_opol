<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('tour_guide_ratings', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('(UUID())'));
            $table->uuid('booking_id')->nullable();
            $table->uuid('tourist_id')->nullable();
            $table->uuid('tour_guide_id')->nullable(); // ✅ ADDED
            $table->integer('rating');  // 1–5
            // ✅ column is 'comment' (Supabase had 'review' — we standardize to 'comment')
            $table->text('comment')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->foreign('booking_id')->references('id')->on('tour_guide_bookings')->nullOnDelete();
            $table->foreign('tourist_id')->references('id')->on('profiles')->nullOnDelete();
            $table->foreign('tour_guide_id')->references('id')->on('profiles')->nullOnDelete(); // ✅ ADDED
        });
    }
    public function down(): void { Schema::dropIfExists('tour_guide_ratings'); }
};