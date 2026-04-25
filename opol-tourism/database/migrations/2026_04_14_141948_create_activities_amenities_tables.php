<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('activities', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('(UUID())'));
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->integer('display_order')->default(0);
            $table->timestamps();
        });

        Schema::create('amenities', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('(UUID())'));
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->integer('display_order')->default(0);
            $table->timestamps();
        });

        Schema::create('tourist_attraction_activities', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('(UUID())'));
            $table->uuid('tourist_attraction_id')->nullable();
            $table->uuid('activity_id')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->foreign('tourist_attraction_id')->references('id')->on('tourist_attractions')->cascadeOnDelete();
            $table->foreign('activity_id')->references('id')->on('activities')->cascadeOnDelete();
        });

        Schema::create('tourist_attraction_amenities', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('(UUID())'));
            $table->uuid('tourist_attraction_id')->nullable();
            $table->uuid('amenity_id')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->foreign('tourist_attraction_id')->references('id')->on('tourist_attractions')->cascadeOnDelete();
            $table->foreign('amenity_id')->references('id')->on('amenities')->cascadeOnDelete();
        });
    }
    public function down(): void {
        Schema::dropIfExists('tourist_attraction_amenities');
        Schema::dropIfExists('tourist_attraction_activities');
        Schema::dropIfExists('amenities');
        Schema::dropIfExists('activities');
    }
};
