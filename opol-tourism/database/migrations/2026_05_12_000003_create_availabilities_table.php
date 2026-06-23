<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('availabilities', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuid()'));

            // The tour_guide or local_provider this availability belongs to
            $table->char('user_id', 36);
            $table->foreign('user_id')
                  ->references('id')->on('profiles')
                  ->cascadeOnDelete();

            $table->date('date');

            // 'available' = guide/provider marked themselves open
            // 'blocked'   = date blocked after a successful booking
            $table->enum('status', ['available', 'blocked'])->default('available');

            $table->timestamps();

            // One record per user per date — no duplicates
            $table->unique(['user_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('availabilities');
    }
};