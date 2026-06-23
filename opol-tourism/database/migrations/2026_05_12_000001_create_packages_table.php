<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packages', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuid()'));

            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('price', 10, 2);

            // Main cover photo
            $table->text('image_url')->nullable();
            // Additional gallery photos
            $table->json('images')->nullable();

            // Array of tourist_attraction IDs included in this package
            $table->json('spot_ids')->nullable();

            // Free-text description of outsourced services (e.g. "Lunch, Boat ride")
            $table->text('inclusions')->nullable();

            $table->unsignedInteger('duration_days')->default(1);
            $table->unsignedInteger('max_pax')->nullable();

            // Soft archive — no hard deletes
            $table->boolean('is_archived')->default(false);

            $table->char('created_by', 36)->nullable();
            $table->foreign('created_by')
                  ->references('id')->on('profiles')
                  ->nullOnDelete();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('packages');
    }
};