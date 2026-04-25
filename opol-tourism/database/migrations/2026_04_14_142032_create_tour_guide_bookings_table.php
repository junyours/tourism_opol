<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('tour_guide_bookings', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('(UUID())'));
            $table->uuid('tourist_id')->nullable();
            $table->uuid('tour_guide_id')->nullable();
            $table->uuid('package_id')->nullable();
            $table->date('booking_date');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->text('meeting_point')->nullable();
            $table->integer('group_size')->default(1);
            $table->text('notes')->nullable();
            // status: pending | accepted | rejected | pending_confirmation | completed
            $table->string('status')->default('pending');
            $table->decimal('total_price', 10, 2)->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->foreign('tourist_id')->references('id')->on('profiles')->nullOnDelete();
            $table->foreign('tour_guide_id')->references('id')->on('profiles')->nullOnDelete();
            $table->foreign('package_id')->references('id')->on('tour_packages')->nullOnDelete();
        });

        // ✅ NEW: pivot table linking bookings to optional services
        Schema::create('booking_services', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('(UUID())'));
            $table->uuid('booking_id');
            $table->uuid('service_id');
            // Price locked at time of booking so later price changes don't affect old bookings
            $table->decimal('price_at_booking', 10, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('booking_id')->references('id')->on('tour_guide_bookings')->cascadeOnDelete();
            $table->foreign('service_id')->references('id')->on('services')->cascadeOnDelete();
        });
    }
    public function down(): void {
        Schema::dropIfExists('booking_services');
        Schema::dropIfExists('tour_guide_bookings');
    }
};
