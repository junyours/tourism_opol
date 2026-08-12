<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Seeds one row per section (about/highlights/spots/get-app) into the
// existing landing_highlights table, reusing its 'section' discriminator
// column the same way 'hero' and 'terrain' already do. Each row only
// really needs media_type/media_url — title/description/icon/eyebrow
// stay null since these rows exist purely to hold optional background
// media, not content.
return new class extends Migration
{
    public function up(): void
    {
        // 'section' was defined as an ENUM restricted to the original
        // three values ('hero', 'terrain', 'highlight'), which silently
        // rejects/truncates anything else in MySQL — that's what caused
        // the "Data truncated for column 'section'" error on the first
        // run of this migration. Widened to VARCHAR so it can hold the
        // 4 new section-background values below, and so future sections
        // don't need another schema migration just to add a string value.
        DB::statement("ALTER TABLE landing_highlights MODIFY section VARCHAR(50) NOT NULL");

        $sections = ['about_bg', 'highlights_bg', 'spots_bg', 'appband_bg'];

        foreach ($sections as $section) {
            $exists = DB::table('landing_highlights')->where('section', $section)->exists();
            if ($exists) continue;

            DB::table('landing_highlights')->insert([
                'id'         => (string) Str::uuid(),
                'section'    => $section,
                'title'      => '',
                'media_type' => 'none',
                'media_url'  => null,
                'sort_order' => 0,
                'is_active'  => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('landing_highlights')
            ->whereIn('section', ['about_bg', 'highlights_bg', 'spots_bg', 'appband_bg'])
            ->delete();
    }
};