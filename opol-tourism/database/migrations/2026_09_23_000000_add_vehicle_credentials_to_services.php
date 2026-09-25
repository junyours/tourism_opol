<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // All 5 fields are meaningful only for transportation-category
        // services (category_id === 24) — same optionality pattern
        // already established for base_fare/price_per_km on this same
        // table, enforced at the application layer (required_if in the
        // controller's validation, and conditionally in the mobile
        // form), not at the schema level.
        Schema::table('services', function (Blueprint $table) {
            $table->enum('vehicle_type', ['motorcycle', 'tricycle', 'van', 'jeep'])->nullable()->after('price_per_km');
            $table->string('license_image')->nullable()->after('vehicle_type');
            $table->date('license_expiry')->nullable()->after('license_image');
            $table->string('vehicle_registration_image')->nullable()->after('license_expiry');
            $table->date('vehicle_registration_expiry')->nullable()->after('vehicle_registration_image');
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn([
                'vehicle_type',
                'license_image',
                'license_expiry',
                'vehicle_registration_image',
                'vehicle_registration_expiry',
            ]);
        });
    }
};