<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Manual, admin-controlled toggle — independent of whether any
        // attraction the package includes is active or not. Lets an admin
        // disable a whole package for reasons unrelated to any single
        // attraction (e.g. the guide who normally runs it is unavailable,
        // pricing needs revisiting, etc). Defaults true so every existing
        // package stays exactly as available as it already was.
        Schema::table('packages', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('is_archived');
        });
    }

    public function down(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->dropColumn('is_active');
        });
    }
};