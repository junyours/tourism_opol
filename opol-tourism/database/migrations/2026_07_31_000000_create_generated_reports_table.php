<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * This table was missing entirely — the GeneratedReport model and
     * every place that uses it (ReportController::generateAndExport()'s
     * "Download & Save" path, savedReports(), deleteReport(), and the
     * Saved Reports page itself) all assumed it existed, but no
     * migration for it was ever created. Both saving a report and simply
     * viewing the Saved Reports list were throwing "table doesn't exist"
     * SQL errors as a result.
     */
    public function up(): void
    {
        Schema::create('generated_reports', function (Blueprint $table) {
            $table->char('id', 36)->primary();
            $table->string('title');
            // 'visitors' | 'spots' | 'demographics' | 'bookings' | 'salary'
            $table->string('type');
            // 'pdf' | 'excel'
            $table->string('format');
            // Whatever filters were active when generated (month, year,
            // etc.) — stored as JSON so the Saved Reports page can filter
            // by period without needing separate columns per filter type.
            $table->json('filters')->nullable();
            $table->string('file_name');
            // Wherever the actual file ended up (Supabase storage URL) —
            // nullable in case upload ever fails but we still want the
            // metadata row.
            $table->text('file_url')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->char('generated_by', 36)->nullable();
            $table->timestamps();

            $table->foreign('generated_by')
                  ->references('id')->on('profiles')
                  ->nullOnDelete();

            $table->index('type');
            $table->index('format');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generated_reports');
    }
};