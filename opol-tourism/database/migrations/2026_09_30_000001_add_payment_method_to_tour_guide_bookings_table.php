<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Nothing currently records HOW a booking was paid (GCash, card, QR Ph...).
// The tourist's Payment History detail view shows this, so it needs a real
// place to live rather than being invented at display time.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tour_guide_bookings', function (Blueprint $table) {
            $table->string('payment_method', 30)->nullable()->after('payment_reference');
        });
    }

    public function down(): void
    {
        Schema::table('tour_guide_bookings', function (Blueprint $table) {
            $table->dropColumn('payment_method');
        });
    }
};