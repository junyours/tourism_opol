<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // When an approved service_only / custom booking must be paid by, or it is
    // cancelled automatically. Set when the booking becomes ready to pay.
    public function up(): void
    {
        Schema::table('tour_guide_bookings', function (Blueprint $table) {
            $table->timestamp('payment_due_at')->nullable()->after('paid_at');
        });
    }

    public function down(): void
    {
        Schema::table('tour_guide_bookings', function (Blueprint $table) {
            $table->dropColumn('payment_due_at');
        });
    }
};