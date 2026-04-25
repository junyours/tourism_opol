<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('salary_requests', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('(UUID())'));
            $table->integer('month');
            $table->integer('year');
            $table->integer('total_guides')->nullable();
            $table->decimal('total_amount', 10, 2)->nullable();
            $table->string('status')->default('draft');  // draft | submitted | received | paid
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->text('notes')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->foreign('created_by')->references('id')->on('profiles')->nullOnDelete();
        });

        Schema::create('salary_request_items', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('(UUID())'));
            $table->uuid('salary_request_id')->nullable();
            $table->uuid('tour_guide_id')->nullable();
            $table->integer('total_packages')->nullable();
            $table->decimal('total_earnings', 10, 2)->nullable();
            $table->boolean('is_paid')->default(false);
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();

            $table->foreign('salary_request_id')->references('id')->on('salary_requests')->cascadeOnDelete();
            $table->foreign('tour_guide_id')->references('id')->on('profiles')->nullOnDelete();
        });
    }
    public function down(): void {
        Schema::dropIfExists('salary_request_items');
        Schema::dropIfExists('salary_requests');
    }
};
