<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // A custom tour is made of the guide plus each add-on service, and each
    // part is approved or rejected on its own. This holds the GUIDE's part
    // (pending / accepted / rejected) separately from the tour's overall
    // status, so a guide saying no doesn't reject the whole tour while other
    // parts are still pending or approved. Only used for custom tours.
    public function up(): void
    {
        Schema::table('tour_guide_bookings', function (Blueprint $table) {
            $table->string('guide_status', 20)->default('pending');
        });

        // Carry existing custom tours over: what the guide decided used to BE the tour's status.
        DB::table('tour_guide_bookings')->where('booking_type', 'custom')
            ->whereIn('status', ['accepted', 'paid', 'completed'])
            ->update(['guide_status' => 'accepted']);
        DB::table('tour_guide_bookings')->where('booking_type', 'custom')
            ->where('status', 'rejected')
            ->update(['guide_status' => 'rejected']);
    }

    public function down(): void
    {
        Schema::table('tour_guide_bookings', function (Blueprint $table) {
            $table->dropColumn('guide_status');
        });
    }
};