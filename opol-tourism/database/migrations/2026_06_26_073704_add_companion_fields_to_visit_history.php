<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('visit_history', function (Blueprint $table) {
            // NULL = main tourist, filled = companion
            $table->string('companion_name')->nullable()->after('origin');
            // tourist_id of who scanned — filled for companions, NULL for main tourist
            $table->uuid('scanned_by')->nullable()->after('companion_name');
            // true = the person who physically scanned
            $table->boolean('is_scanner')->default(false)->after('scanned_by');
            // solo | me_and_companions | others_only
            $table->string('visit_type')->default('solo')->after('is_scanner');
        });
    }

    public function down(): void {
        Schema::table('visit_history', function (Blueprint $table) {
            $table->dropColumn(['companion_name', 'scanned_by', 'is_scanner', 'visit_type']);
        });
    }
};