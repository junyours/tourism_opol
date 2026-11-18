<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Safe to run even if you already ran the earlier version of this
    // migration: each index is only created when it doesn't exist yet.
    private array $indexes = [
        'idx_vh_visited_at'         => ['visited_at'],
        'idx_vh_tourist_spot_time'  => ['tourist_id', 'tourist_spot_id', 'visited_at'],
        'idx_vh_scanner_spot_time'  => ['scanned_by', 'tourist_spot_id', 'visited_at'],
    ];

    private function hasIndex(string $name): bool
    {
        return !empty(DB::select('SHOW INDEX FROM visit_history WHERE Key_name = ?', [$name]));
    }

    public function up(): void
    {
        foreach ($this->indexes as $name => $columns) {
            if ($this->hasIndex($name)) continue;

            Schema::table('visit_history', function (Blueprint $table) use ($name, $columns) {
                $table->index($columns, $name);
            });
        }
    }

    public function down(): void
    {
        foreach (array_keys($this->indexes) as $name) {
            if (!$this->hasIndex($name)) continue;

            Schema::table('visit_history', function (Blueprint $table) use ($name) {
                $table->dropIndex($name);
            });
        }
    }
};