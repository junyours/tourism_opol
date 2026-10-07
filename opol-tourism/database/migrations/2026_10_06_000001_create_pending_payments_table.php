<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('pending_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tourist_id')->index();
            $table->string('kind', 20)->default('package');
            $table->string('paymongo_link_id')->nullable()->unique();
            $table->json('payload');                              // what was being booked
            $table->decimal('amount', 10, 2);
            // pending | confirmed | expired | cancelled | needs_review
            $table->string('status', 20)->default('pending')->index();
            $table->string('failure_reason')->nullable();
            $table->uuid('booking_id')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pending_payments');
    }
};