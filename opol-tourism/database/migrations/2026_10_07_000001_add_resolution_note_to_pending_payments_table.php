<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pending_payments', function (Blueprint $table) {
            // What the admin did with a needs_review payment (reassigned / handled outside).
            // Status values now also include: resolved
            $table->string('resolution_note', 500)->nullable()->after('failure_reason');
        });
    }

    public function down(): void
    {
        Schema::table('pending_payments', function (Blueprint $table) {
            $table->dropColumn('resolution_note');
        });
    }
};