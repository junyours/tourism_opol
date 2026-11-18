<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visit_history', function (Blueprint $table) {
            $table->index(['origin', 'visited_at', 'country'], 'idx_vh_origin_visited_country');
        });
    }

    public function down(): void
    {
        Schema::table('visit_history', function (Blueprint $table) {
            $table->dropIndex('idx_vh_origin_visited_country');
        });
    }
};