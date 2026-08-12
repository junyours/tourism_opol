<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('landing_highlights', function (Blueprint $table) {
            // Discriminator — which landing page section this row belongs
            // to. Existing rows default to 'highlight' (their original
            // meaning), so nothing about the current Highlights gallery
            // changes for rows that already exist.
            $table->enum('section', ['hero', 'terrain', 'highlight'])->default('highlight')->after('id');
            // Only used by 'terrain' rows — a bootstrap icon class name.
            $table->string('icon')->nullable()->after('title');
            // Only used by 'hero' rows — the small label above the title.
            $table->string('eyebrow')->nullable()->after('icon');
        });

        // Extend media_type to also allow 'none' — only the Hero section
        // can legitimately have no media at all (text-only), which the
        // original image/video-only enum (built for Highlights, where
        // every row always has one or the other) didn't account for.
        DB::statement("ALTER TABLE landing_highlights MODIFY media_type ENUM('image','video','none') DEFAULT 'image'");
        // media_url can now legitimately be empty for 'none' rows.
        DB::statement("ALTER TABLE landing_highlights MODIFY media_url VARCHAR(255) NULL");

        $now = now();

        // Hero — exactly one row, section='hero'. Seeded with the
        // current hardcoded copy so nothing changes visually until an
        // admin edits it.
        DB::table('landing_highlights')->insert([
            'id'           => (string) Str::uuid(),
            'section'      => 'hero',
            'eyebrow'      => 'Misamis Oriental, Philippines',
            'title'        => 'Coast, plains, and hinterland — all one municipality.',
            'description'  => "Opol isn't just a coastline. It's Macajalar Bay on one edge, farmland and flatland through the middle, and highland barangays rising into the hinterland — mapped, rated, and ready to explore.",
            'media_type'   => 'none',
            'media_url'    => null,
            'sort_order'   => 0,
            'is_active'    => true,
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);

        // Terrain cards — exactly 3 rows, section='terrain', in order.
        $cards = [
            ['icon' => 'bi-water',    'title' => 'Coastal',    'desc' => 'Macajalar Bay shoreline — beaches, coastal barangays, and the view Opol is best known for.'],
            ['icon' => 'bi-tree',     'title' => 'Plains',     'desc' => 'The flatland stretch between coast and highland — farmland, residential barangays, everyday Opol.'],
            ['icon' => 'bi-triangle', 'title' => 'Hinterland', 'desc' => 'Upland barangays rising into the highlands — cooler, greener, and far less visited than the coast.'],
        ];
        foreach ($cards as $i => $c) {
            DB::table('landing_highlights')->insert([
                'id'          => (string) Str::uuid(),
                'section'     => 'terrain',
                'icon'        => $c['icon'],
                'title'       => $c['title'],
                'description' => $c['desc'],
                'media_type'  => 'none', // terrain cards don't use media at all
                'media_url'   => null,
                'sort_order'  => $i + 1,
                'is_active'   => true,
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('landing_highlights')->whereIn('section', ['hero', 'terrain'])->delete();
        Schema::table('landing_highlights', function (Blueprint $table) {
            $table->dropColumn(['section', 'icon', 'eyebrow']);
        });
    }
};