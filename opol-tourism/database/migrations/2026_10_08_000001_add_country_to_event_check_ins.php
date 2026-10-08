<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('event_check_ins') && !Schema::hasColumn('event_check_ins', 'country')) {
            Schema::table('event_check_ins', function (Blueprint $table) {
                $table->string('country', 100)->nullable()->after('origin');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('event_check_ins') && Schema::hasColumn('event_check_ins', 'country')) {
            Schema::table('event_check_ins', function (Blueprint $table) {
                $table->dropColumn('country');
            });
        }
    }
};