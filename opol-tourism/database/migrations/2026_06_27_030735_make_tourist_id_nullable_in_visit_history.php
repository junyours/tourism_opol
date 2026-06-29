<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('visit_history', function (Blueprint $table) {
            // Drop the existing foreign key first
            $table->dropForeign(['tourist_id']);
            // Make nullable
            $table->uuid('tourist_id')->nullable()->change();
            // Re-add as nullable foreign key
            $table->foreign('tourist_id')
                  ->references('id')
                  ->on('profiles')
                  ->nullOnDelete();
        });
    }

    public function down(): void {
        Schema::table('visit_history', function (Blueprint $table) {
            $table->dropForeign(['tourist_id']);
            $table->uuid('tourist_id')->nullable(false)->change();
            $table->foreign('tourist_id')
                  ->references('id')
                  ->on('profiles')
                  ->cascadeOnDelete();
        });
    }
};