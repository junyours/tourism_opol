<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// One row per tourist who tapped "Notify Me" on an event. notified_at
// stays null until the reminder email actually goes out (the day
// before the event) — the scheduled command below uses that to avoid
// sending the same reminder twice.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('event_id');
            $table->uuid('tourist_id');
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();

            $table->foreign('event_id')->references('id')->on('events')->onDelete('cascade');
            // One subscription per tourist per event — tapping "Notify
            // Me" twice shouldn't create duplicate rows or send two
            // reminder emails.
            $table->unique(['event_id', 'tourist_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_notifications');
    }
};