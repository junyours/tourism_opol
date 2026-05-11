<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     * Adds approval_status and rejection_reason to profiles table.
     * - approval_status: 'approved' by default (existing users unaffected)
     *   Possible values: 'pending', 'approved', 'rejected'
     * - rejection_reason: filled by barangay_staff when rejecting a local_provider
     */
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->string('approval_status')->default('approved')->after('role');
            $table->text('rejection_reason')->nullable()->after('approval_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn(['approval_status', 'rejection_reason']);
        });
    }
};