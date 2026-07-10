<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('tour_guide_bookings', function (Blueprint $table) {
            $table->string('paymongo_link_id')->nullable()->after('total_price');
            $table->string('paymongo_reference')->nullable()->after('paymongo_link_id');
            $table->string('payment_reference')->nullable()->after('paymongo_reference');
            $table->timestamp('paid_at')->nullable()->after('payment_reference');
        });
    }

    public function down(): void {
        Schema::table('tour_guide_bookings', function (Blueprint $table) {
            $table->dropColumn(['paymongo_link_id', 'paymongo_reference', 'payment_reference', 'paid_at']);
        });
    }
};