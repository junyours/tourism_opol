<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('landing_highlights', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->text('description')->nullable();
            // 'image' — stored file, same as login_slides.
            // 'video' — external URL (e.g. YouTube/Vimeo embed link),
            // not an uploaded file — keeps this table simple and avoids
            // needing video transcoding/storage.
            $table->enum('media_type', ['image', 'video'])->default('image');
            $table->string('media_url'); // relative storage path for images, full URL for videos
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->uuid('created_by_id')->nullable();
            $table->string('created_by_name')->nullable();
            $table->uuid('updated_by_id')->nullable();
            $table->string('updated_by_name')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('landing_highlights');
    }
};