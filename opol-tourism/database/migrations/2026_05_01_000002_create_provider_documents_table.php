<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    /**
     * Run the migrations.
     * Creates provider_documents table for storing barangay documents
     * uploaded by local_provider users during registration.
     * Multiple documents can be uploaded per provider.
     */
    public function up(): void
    {
        Schema::create('provider_documents', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('(UUID())'));

            // The local_provider profile this document belongs to
            $table->uuid('provider_id');

            // Stored file path (e.g. 'provider_documents/uuid.jpg')
            $table->text('file_url');

            // Original file name for display purposes
            $table->string('file_name')->nullable();

            // Document type label (e.g. 'barangay_certificate', 'valid_id', 'business_permit')
            $table->string('file_type')->nullable();

            $table->timestamps();

            $table->foreign('provider_id')
                  ->references('id')
                  ->on('profiles')
                  ->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('provider_documents');
    }
};