<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visit_history', function (Blueprint $table) {
            $table->index('sex', 'idx_vh_sex');
            $table->index(['origin', 'country'], 'idx_vh_origin_country');
            $table->index(['visited_at', 'origin'], 'idx_vh_visited_origin');
            $table->index(['visited_at', 'sex'], 'idx_vh_visited_sex');
            $table->index(['visited_at', 'tourist_spot_id'], 'idx_vh_visited_spot');
        });
    }

    public function down(): void
    {
        Schema::table('visit_history', function (Blueprint $table) {
            foreach (['idx_vh_sex', 'idx_vh_origin_country', 'idx_vh_visited_origin',
                      'idx_vh_visited_sex', 'idx_vh_visited_spot'] as $name) {
                $table->dropIndex($name);
            }
        });
    }
};