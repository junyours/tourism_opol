<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The existing notified_at column tracks the day-before reminder only.
// A single subscription can now receive TWO separate reminders over its
// lifecycle (day-before AND event-day), so each needs its own
// independent "have we sent this one yet" marker.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_notifications', function (Blueprint $table) {
            $table->timestamp('event_day_notified_at')->nullable()->after('notified_at');
        });
    }

    public function down(): void
    {
        Schema::table('event_notifications', function (Blueprint $table) {
            $table->dropColumn('event_day_notified_at');
        });
    }
};