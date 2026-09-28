<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A custom tour's services are now completed one by one (by the admin, or by the
 * provider who owns each), so a service row can be 'completed' — not only
 * pending / approved / rejected. If `status` was created as an ENUM of those
 * three, the database refuses 'completed' and every completion fails with a
 * 500 ("Data truncated for column 'status'").
 *
 * A plain short string accepts every value we use and can't hit this again.
 * Existing rows keep their current value.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_service_statuses', function (Blueprint $table) {
            $table->string('status', 20)->default('pending')->change();
        });
    }

    public function down(): void
    {
        // Intentionally left as-is: narrowing this back to an ENUM would fail (or
        // truncate) as soon as any row holds 'completed'.
    }
};