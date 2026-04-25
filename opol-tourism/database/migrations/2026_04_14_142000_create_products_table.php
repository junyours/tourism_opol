<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('products', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('(UUID())'));
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->decimal('price', 10, 2)->nullable();
            $table->string('unit')->nullable();
            $table->integer('stock_quantity')->nullable();
            $table->uuid('provider_id')->nullable();
            $table->string('provider_type')->nullable();
            $table->text('location')->nullable();
            $table->json('locations')->nullable();
            $table->text('image_url')->nullable();
            $table->json('images')->nullable();
            $table->string('contact_person')->nullable();
            $table->string('contact_phone')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('status')->default('pending');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_archived')->default(false);
            $table->uuid('created_by')->nullable();
            $table->uuid('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('available_until')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->integer('barangay_id')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('category_id')->references('id')->on('categories')->nullOnDelete();
            $table->foreign('provider_id')->references('id')->on('profiles')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('profiles')->nullOnDelete();
            $table->foreign('approved_by')->references('id')->on('profiles')->nullOnDelete();
            $table->foreign('barangay_id')->references('id')->on('barangays')->nullOnDelete();
        });
    }
    public function down(): void { Schema::dropIfExists('products'); }
};
