<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Two things:
// 1. Adds qr_code_data / qr_code_url to the existing 'events' table —
//    same column names/shapes as tourist_attractions, so the QR
//    generation code can mirror AdminSpotsController::generateQRCode()
//    exactly.
// 2. Creates event_check_ins — a new table rather than reusing
//    visit_history, because visit_history.tourist_spot_id is NOT NULL
//    and every row assumes an authenticated app scan (tourist_id from
//    the session). Event check-ins happen on a public web page with NO
//    login — every person (solo, companion, or guest) is just a name/
//    sex/origin entry, closer in shape to a walk-up companion record
//    than an authenticated visit.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->text('qr_code_url')->nullable()->after('poster_url');
            $table->text('qr_code_data')->nullable()->after('qr_code_url');
            // Distinguishes a celebration/festival ('event' — fiesta,
            // crowning night) from a community activity ('activity' —
            // tree planting, cleanup drive). Same table, same QR/
            // check-in flow either way — this is purely a label/filter,
            // not a structural difference.
            $table->enum('type', ['event', 'activity'])->default('event')->after('name');
        });

        Schema::create('event_check_ins', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('event_id');
            $table->string('name');
            $table->string('sex')->nullable();
            $table->string('origin')->nullable();
            // 'solo' | 'me_and_companions' | 'others_only' — same
            // vocabulary as visit_history.visit_type, so anything already
            // built around those three values (reports, exports) can
            // treat this table consistently if it's ever combined with
            // spot visit data.
            $table->string('visit_type')->default('solo');
            // Groups everyone who checked in together in the same web
            // form submission — lets the admin/report side show "this
            // group of 4 checked in together" rather than 4 disconnected
            // rows with no relationship to each other.
            $table->uuid('submission_id');
            $table->timestamp('checked_in_at');
            $table->timestamps();

            $table->foreign('event_id')->references('id')->on('events')->onDelete('cascade');
            $table->index(['event_id', 'checked_in_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_check_ins');
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['qr_code_url', 'qr_code_data', 'type']);
        });
    }
};