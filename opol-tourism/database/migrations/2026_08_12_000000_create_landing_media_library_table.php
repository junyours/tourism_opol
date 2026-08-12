<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Tracks every locally-uploaded photo/video used across Hero and the 4
// section backgrounds — one row per upload. Replacing a section's media
// no longer just overwrites the pointer and leaves the old file
// orphaned on disk; the old upload stays listed here so it can be
// reused (pointed back to) or permanently deleted (DB row + disk file
// together) from the admin UI.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('landing_media_library', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // 'hero' / 'about_bg' / 'highlights_bg' / 'spots_bg' / 'appband_bg'
            // — same discriminator values as landing_highlights.section.
            $table->string('context', 50);
            $table->enum('media_type', ['image', 'video']);
            // Relative storage path for uploaded files. External video
            // links (YouTube/Vimeo) are deliberately never inserted here
            // — there's no local file to track or clean up for those.
            $table->string('media_url', 500);
            $table->string('original_filename')->nullable();
            $table->uuid('created_by_id')->nullable();
            $table->string('created_by_name')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('context');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('landing_media_library');
    }
};