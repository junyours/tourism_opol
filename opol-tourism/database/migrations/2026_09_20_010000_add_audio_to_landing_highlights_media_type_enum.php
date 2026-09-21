<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // media_type on landing_highlights is a MySQL ENUM, and 'audio'
        // was never one of its allowed values — confirmed by the actual
        // insert failure ("Data truncated for column 'media_type'"),
        // since an ENUM's value list can only be seen from the real
        // schema, not inferred from how the app happens to use it.
        // Explicitly re-lists every value already in use ('none',
        // 'image', 'video') alongside the new 'audio' one, rather than
        // assuming — MODIFY COLUMN replaces the whole enum definition,
        // so any value left out here would silently become invalid for
        // existing rows.
        DB::statement("ALTER TABLE landing_highlights MODIFY media_type ENUM('none', 'image', 'video', 'audio') NOT NULL DEFAULT 'none'");
    }

    public function down(): void
    {
        // Reverting: any row already using 'audio' (a Background Music
        // track) would violate the narrowed enum and fail — deleting
        // those rows first keeps the rollback itself safe to run,
        // rather than leaving it to fail partway through.
        DB::table('landing_highlights')->where('section', 'music')->delete();
        DB::statement("ALTER TABLE landing_highlights MODIFY media_type ENUM('none', 'image', 'video') NOT NULL DEFAULT 'none'");
    }
};