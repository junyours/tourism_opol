<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('tourist_attractions', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('(UUID())'));
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->text('address')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->text('image_url')->nullable();
            $table->json('images')->nullable();
            $table->string('status')->default('pending');  // pending | approved | rejected
            $table->boolean('is_active')->default(true);
            $table->boolean('is_archived')->default(false);
            $table->decimal('entrance_fee', 10, 2)->nullable();
            $table->json('operating_hours')->nullable();
            $table->string('contact_person')->nullable();
            $table->string('contact_phone')->nullable();
            $table->string('contact_email')->nullable();
            $table->text('qr_code_url')->nullable();
            $table->text('qr_code_data')->nullable();
            $table->decimal('weather_lat', 10, 7)->nullable();
            $table->decimal('weather_lng', 10, 7)->nullable();
            $table->uuid('created_by')->nullable();
            $table->uuid('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->integer('total_visits')->default(0);
            $table->decimal('average_rating', 3, 2)->default(0.00);
            $table->integer('barangay_id')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('category_id')->references('id')->on('categories')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('profiles')->nullOnDelete();
            $table->foreign('approved_by')->references('id')->on('profiles')->nullOnDelete();
            $table->foreign('barangay_id')->references('id')->on('barangays')->nullOnDelete();
        });
    }
    public function down(): void { Schema::dropIfExists('tourist_attractions'); }
};
