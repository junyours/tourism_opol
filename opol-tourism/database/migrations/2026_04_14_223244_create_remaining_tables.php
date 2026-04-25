<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {

        // ── personal_access_tokens (Laravel Sanctum) ──────────
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('tokenable_type');
            $table->string('tokenable_id');   // string to support UUID
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['tokenable_type', 'tokenable_id']);
        });

        // ── password_reset_tokens ──────────────────────────────
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        // ── notifications ──────────────────────────────────────
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('(UUID())'));
            $table->uuid('user_id');
            $table->string('title');
            $table->text('message');
            $table->string('type')->nullable();
            $table->string('related_type')->nullable();
            $table->uuid('related_id')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->foreign('user_id')->references('id')->on('profiles')->cascadeOnDelete();
        });

        // ── visit_history ──────────────────────────────────────
        Schema::create('visit_history', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('(UUID())'));
            $table->uuid('tourist_id');
            $table->uuid('tourist_spot_id');
            $table->timestamp('visited_at')->nullable();
            $table->string('check_in_method')->nullable();
            $table->integer('duration_minutes')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->text('notes')->nullable();
            $table->string('sex')->nullable();
            $table->string('origin')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->foreign('tourist_id')->references('id')->on('profiles')->cascadeOnDelete();
            $table->foreign('tourist_spot_id')->references('id')->on('tourist_attractions')->cascadeOnDelete();
        });

        // ── reviews ────────────────────────────────────────────
        Schema::create('reviews', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('(UUID())'));
            $table->uuid('user_id');
            $table->uuid('tourist_spot_id')->nullable();
            $table->uuid('product_id')->nullable();
            $table->uuid('service_id')->nullable();
            $table->integer('rating');
            $table->string('title')->nullable();
            $table->text('comment')->nullable();
            $table->json('images')->nullable();
            $table->boolean('is_visible')->default(true);
            $table->boolean('is_archived')->default(false);
            $table->boolean('flagged')->default(false);
            $table->text('flagged_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('user_id')->references('id')->on('profiles')->cascadeOnDelete();
            $table->foreign('tourist_spot_id')->references('id')->on('tourist_attractions')->nullOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->nullOnDelete();
            $table->foreign('service_id')->references('id')->on('services')->nullOnDelete();
        });

        // ── events ─────────────────────────────────────────────
        Schema::create('events', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('(UUID())'));
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->dateTime('start_date');
            $table->dateTime('end_date');
            $table->string('location')->nullable();
            $table->text('venue')->nullable();
            $table->text('poster_url')->nullable();
            $table->json('images')->nullable();
            $table->string('contact_person')->nullable();
            $table->string('contact_phone')->nullable();
            $table->string('contact_email')->nullable();
            $table->boolean('notify_enabled')->default(false);
            $table->integer('max_attendees')->nullable();
            $table->boolean('registration_required')->default(false);
            $table->string('status')->default('upcoming');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_archived')->default(false);
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('created_by')->references('id')->on('profiles')->nullOnDelete();
        });

        // ── login_slides ───────────────────────────────────────
        Schema::create('login_slides', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('(UUID())'));
            $table->string('platform')->default('web');  // web | mobile
            $table->string('title');
            $table->string('subtitle')->nullable();
            $table->string('tag')->nullable();
            $table->text('image_url');
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->string('created_by_name')->nullable();
            $table->string('updated_by_name')->nullable();
            $table->uuid('created_by_id')->nullable();
            $table->uuid('updated_by_id')->nullable();
            $table->timestamps();
        });

        // ── cache ──────────────────────────────────────────────
        Schema::create('cache', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->integer('expiration');
        });

        Schema::create('cache_locks', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('owner');
            $table->integer('expiration');
        });
    }

    public function down(): void {
        Schema::dropIfExists('cache_locks');
        Schema::dropIfExists('cache');
        Schema::dropIfExists('login_slides');
        Schema::dropIfExists('events');
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('visit_history');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('personal_access_tokens');
    }
};
