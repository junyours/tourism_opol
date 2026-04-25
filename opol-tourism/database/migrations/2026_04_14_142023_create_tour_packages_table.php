<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('tour_packages', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('(UUID())'));
            $table->uuid('tour_guide_id')->nullable();
            $table->uuid('created_by')->nullable();
            $table->string('name');
            $table->text('description')->nullable();
            $table->json('spots_included')->nullable();
            $table->integer('duration_hours')->nullable();
            $table->decimal('price', 10, 2)->nullable();
            $table->integer('max_group_size')->default(10);
            $table->text('meeting_point')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_archived')->default(false);
            $table->timestamps();

            $table->foreign('tour_guide_id')->references('id')->on('profiles')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('profiles')->nullOnDelete();
        });
    }
    public function down(): void { Schema::dropIfExists('tour_packages'); }
};
