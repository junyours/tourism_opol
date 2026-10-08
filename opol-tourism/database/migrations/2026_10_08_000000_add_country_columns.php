<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Foreign visitors: remember WHICH country (shown in the admin dashboard's Top Countries).
return new class extends Migration
{
    public function up(): void
    {
        foreach (['profiles', 'companions', 'visit_history'] as $table) {
            if (Schema::hasTable($table) && !Schema::hasColumn($table, 'country')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->string('country', 100)->nullable()->after('origin');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['profiles', 'companions', 'visit_history'] as $table) {
            if (Schema::hasColumn($table, 'country')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('country'));
            }
        }
    }
};