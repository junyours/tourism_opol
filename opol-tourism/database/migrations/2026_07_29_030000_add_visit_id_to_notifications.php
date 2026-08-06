<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            if (!Schema::hasColumn('notifications', 'visit_id')) {
                // Lets a check-in notification carry the SPECIFIC visit it's
                // about (not just the spot via related_id), so tapping
                // "Review this spot" from a notification can deep-link
                // straight into reviewing that exact visit — instead of
                // only knowing the spot id and having nothing to attach
                // the review to, which is what caused the "The visit id
                // field is required" error.
                $table->char('visit_id', 36)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            if (Schema::hasColumn('notifications', 'visit_id')) {
                $table->dropColumn('visit_id');
            }
        });
    }
};