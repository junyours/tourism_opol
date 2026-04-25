<?php
// ============================================================
// INSTRUCTIONS — run these in order in database/migrations/
// File naming: copy each migration class into its own file
// with the timestamp prefix shown above each class.
// Then run: php artisan migrate
// ============================================================

// ─────────────────────────────────────────────────────────────
// 2024_01_01_000001_create_barangays_table.php
// ─────────────────────────────────────────────────────────────
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('barangays', function (Blueprint $table) {
            $table->integer('id')->autoIncrement();   // INTEGER not UUID
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->integer('display_order')->default(0);
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('barangays'); }
};
