<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthApiController;
use App\Http\Controllers\Api\SpotApiController;
use App\Http\Controllers\Api\ProfileApiController;
use App\Http\Controllers\Api\ReviewApiController;
use App\Http\Controllers\Api\VisitApiController;
use App\Http\Controllers\Api\ProductApiController;
use App\Http\Controllers\Api\EventApiController;
use App\Http\Controllers\Api\NotificationApiController;
use App\Http\Controllers\Api\Provider\ServiceApiController;
use App\Http\Controllers\Admin\SlideshowController;
use App\Http\Controllers\Api\GuideApiController;
use App\Http\Controllers\Api\TouristBookingApiController;
use App\Http\Controllers\Api\Provider\ProviderApiController;

// ── Slideshow (public) ────────────────────────────────────────────────────────
Route::get('/auth/login-slides/web',    [SlideshowController::class, 'publicWebSlides']);
Route::get('/auth/login-slides/mobile', [SlideshowController::class, 'publicMobileSlides']);

// ── Public Auth ───────────────────────────────────────────────────────────────
Route::prefix('auth')->group(function () {
    Route::post('/login',             [AuthApiController::class, 'login']);
    Route::post('/register',          [AuthApiController::class, 'register']);
    Route::post('/forgot-password',   [AuthApiController::class, 'forgotPassword']);
    Route::post('/reset-password',    [AuthApiController::class, 'resetPassword']);

    Route::post('/send-otp',           [AuthApiController::class, 'sendOtp']);
    Route::post('/verify-otp',         [AuthApiController::class, 'verifyOtp']);
    Route::post('/reset-password-otp', [AuthApiController::class, 'resetPasswordOtp']);

    Route::post('/approval-status',   [AuthApiController::class, 'approvalStatus']);
    Route::post('/resubmit',          [AuthApiController::class, 'resubmit']);
});

// ── Public ────────────────────────────────────────────────────────────────────
Route::get('/spots',          [SpotApiController::class, 'index']);
Route::get('/spots/{id}',     [SpotApiController::class, 'show']);
Route::get('/categories',     [SpotApiController::class, 'categories']);
Route::get('/barangays',      [SpotApiController::class, 'barangays']);
Route::get('/products',       [ProductApiController::class, 'index']);
Route::get('/products/{id}',  [ProductApiController::class, 'show']);
Route::get('/events',         [EventApiController::class, 'index']);
Route::get('/events/{id}',    [EventApiController::class, 'show']);
Route::get('/services',       [ServiceApiController::class, 'index']);
Route::get('/services/{id}',  [ServiceApiController::class, 'show']);
Route::get('/config',         fn() => response()->json(['mapbox_token' => env('MAPBOX_TOKEN')]));

// ── Public Guides & Packages ──────────────────────────────────────────────────
Route::get('/guides',          [TouristBookingApiController::class, 'guides']);
Route::get('/packages',        [TouristBookingApiController::class, 'packages']);
Route::get('/packages/{id}',   [TouristBookingApiController::class, 'showPackage']);

// ── Authenticated (any role) ──────────────────────────────────────────────────
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout',             [AuthApiController::class, 'logout']);
    Route::get('/auth/me',                  [AuthApiController::class, 'me']);

    Route::post('/auth/change-password/otp',         [AuthApiController::class, 'changePasswordWithOtp']);
    Route::post('/auth/change-password/current',     [AuthApiController::class, 'changePasswordWithCurrent']);
    Route::post('/auth/change-password/first-login', [AuthApiController::class, 'changePasswordFirstLogin']);

    Route::get('/notifications',            [NotificationApiController::class, 'index']);
    Route::post('/notifications/{id}/read', [NotificationApiController::class, 'markRead']);
    Route::post('/notifications/read-all',  [NotificationApiController::class, 'markAllRead']);
    Route::delete('/notifications/{id}',    [NotificationApiController::class, 'destroy']);
    Route::delete('/notifications',         [NotificationApiController::class, 'destroyAll']);
});

// ── Tourist ───────────────────────────────────────────────────────────────────
Route::middleware(['auth:sanctum', 'api.role:tourist'])->group(function () {
    Route::get('/profile',                    [ProfileApiController::class, 'show']);
    Route::put('/profile',                    [ProfileApiController::class, 'update']);
    Route::post('/profile/avatar',            [ProfileApiController::class, 'uploadAvatar']);
    Route::get('/profile/logs',               [ProfileApiController::class, 'logs']);
    Route::get('/profile/footprint/{spotId}', [ProfileApiController::class, 'footprint']);
    Route::post('/spots/{id}/checkin',        [SpotApiController::class, 'checkIn']);
    Route::get('/visits',                     [VisitApiController::class, 'index']);
    Route::get('/visits/stats',               [VisitApiController::class, 'stats']);
    Route::post('/reviews',                   [ReviewApiController::class, 'store']);
    Route::put('/reviews/{id}',               [ReviewApiController::class, 'update']);
    Route::get('/reviews/mine',               [ReviewApiController::class, 'mine']);
    Route::delete('/reviews/{id}',            [ReviewApiController::class, 'destroy']);

    // ── Bookings ──────────────────────────────────────────────
    // IMPORTANT: static routes must come BEFORE {id} wildcard routes
    Route::get ('/bookings/mine',                  [TouristBookingApiController::class, 'mine']);
    Route::post('/bookings/package',               [TouristBookingApiController::class, 'createPackage']);
    Route::post('/bookings/custom',                [TouristBookingApiController::class, 'createCustom']);
    Route::post('/bookings/service-only',          [TouristBookingApiController::class, 'createServiceOnly']);

    // {id} wildcard routes
    Route::post('/bookings/{id}/confirm',          [TouristBookingApiController::class, 'confirm']);
    Route::post('/bookings/{id}/confirm-payment',  [TouristBookingApiController::class, 'confirmPayment']); // ← ADDED
    Route::post('/bookings/{id}/rate',             [TouristBookingApiController::class, 'rate']);
    Route::post('/bookings/{id}/resubmit',         [TouristBookingApiController::class, 'resubmit']);
});

// ── Tour Guide ────────────────────────────────────────────────────────────────
Route::middleware(['auth:sanctum', 'api.role:tour_guide'])->group(function () {
    Route::get('/guide/profile',              [GuideApiController::class, 'profile']);
    Route::put('/guide/profile',              [GuideApiController::class, 'updateProfile']);
    Route::post('/guide/avatar',              [GuideApiController::class, 'uploadAvatar']);
    Route::get('/guide/bookings',             [GuideApiController::class, 'bookings']);
    Route::put('/guide/bookings/{id}/status', [GuideApiController::class, 'updateBookingStatus']);
    Route::get('/guide/earnings/summary',     [GuideApiController::class, 'earningsSummary']);
    Route::get('/guide/earnings/history',     [GuideApiController::class, 'earningsHistory']);
    Route::get('/guide/ratings',              [GuideApiController::class, 'ratings']);

    // Availability
    Route::get('/guide/availability',         [GuideApiController::class, 'availability']);
    Route::post('/guide/availability',        [GuideApiController::class, 'setAvailability']);
});

// ── Local Provider ────────────────────────────────────────────────────────────
Route::middleware(['auth:sanctum', 'api.role:local_provider'])->prefix('provider')->group(function () {

    // Profile
    Route::put ('/profile',        [ProviderApiController::class, 'updateProfile']);
    Route::post('/profile/avatar', [ProviderApiController::class, 'uploadAvatar']);

    // Stats & Categories
    Route::get('/stats',      [ProviderApiController::class, 'stats']);
    Route::get('/categories', [ProviderApiController::class, 'categories']);

    // Services — static segments MUST come before {id} wildcard
    Route::get   ('/services',                        [ProviderApiController::class, 'myServices']);
    Route::post  ('/services',                        [ProviderApiController::class, 'storeService']);
    Route::get   ('/services/archived',               [ProviderApiController::class, 'archivedServices']);
    Route::get   ('/services/{id}',                   [ProviderApiController::class, 'showService']);
    Route::match (['put', 'post'], '/services/{id}',  [ProviderApiController::class, 'updateService']);
    Route::patch ('/services/{id}/archive',           [ProviderApiController::class, 'archiveService']);
    Route::patch ('/services/{id}/restore',           [ProviderApiController::class, 'restoreService']);

    // Bookings
    Route::get('/bookings',             [ProviderApiController::class, 'myBookings']);
    Route::put('/bookings/{id}/status', [ProviderApiController::class, 'updateBookingStatus']);
});