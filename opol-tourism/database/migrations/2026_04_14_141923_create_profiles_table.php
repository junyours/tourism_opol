<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->string('full_name');
            $table->string('role')->default('tourist'); // tourist | tour_guide | admin
            $table->string('phone')->nullable();
            $table->text('address')->nullable();
            $table->text('bio')->nullable();
            $table->text('avatar_url')->nullable();
            $table->string('sex')->nullable();
            $table->string('origin')->nullable();
            $table->integer('barangay_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_archived')->default(false);
            $table->boolean('email_verified')->default(false);
            $table->timestamp('last_login')->nullable();
            $table->string('remember_token')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('barangay_id')->references('id')->on('barangays')->nullOnDelete();
        });
    }
    public function down(): void { Schema::dropIfExists('profiles'); }
};
