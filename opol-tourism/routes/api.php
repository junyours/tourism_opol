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
use App\Http\Controllers\Api\ServiceApiController;
use App\Http\Controllers\Admin\SlideshowController;
use App\Http\Controllers\Api\GuideApiController;
use App\Http\Controllers\Api\TouristBookingApiController;

// ── Slideshow (public) ────────────────────────────────────────
Route::get('/auth/login-slides/web',    [SlideshowController::class, 'publicWebSlides']);
Route::get('/auth/login-slides/mobile', [SlideshowController::class, 'publicMobileSlides']);

// ── Public Auth ───────────────────────────────────────────────
Route::prefix('auth')->group(function () {
    Route::post('/login',             [AuthApiController::class, 'login']);
    Route::post('/register',          [AuthApiController::class, 'register']);
    Route::post('/forgot-password',   [AuthApiController::class, 'forgotPassword']);
    Route::post('/reset-password',    [AuthApiController::class, 'resetPassword']);

    // ── Mobile OTP ────────────────────────────────────────────
    Route::post('/send-otp',           [AuthApiController::class, 'sendOtp']);
    Route::post('/verify-otp',         [AuthApiController::class, 'verifyOtp']);
    Route::post('/reset-password-otp', [AuthApiController::class, 'resetPasswordOtp']);
});

// ── Public ────────────────────────────────────────────────────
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

// ── Public Guides ─────────────────────────────────────────────
Route::get('/guides', [TouristBookingApiController::class, 'guides']);

// ── Authenticated (any role) ──────────────────────────────────
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout',             [AuthApiController::class, 'logout']);
    Route::get('/auth/me',                  [AuthApiController::class, 'me']);

    // ── Change Password ───────────────────────────────────────
    Route::post('/auth/change-password/otp',     [AuthApiController::class, 'changePasswordWithOtp']);
    Route::post('/auth/change-password/current', [AuthApiController::class, 'changePasswordWithCurrent']);

    Route::get('/notifications',            [NotificationApiController::class, 'index']);
    Route::post('/notifications/{id}/read', [NotificationApiController::class, 'markRead']);
    Route::post('/notifications/read-all',  [NotificationApiController::class, 'markAllRead']);
    Route::delete('/notifications/{id}',    [NotificationApiController::class, 'destroy']);
    Route::delete('/notifications',         [NotificationApiController::class, 'destroyAll']);
});

// ── Tourist ───────────────────────────────────────────────────
Route::middleware(['auth:sanctum', 'api.role:tourist'])->group(function () {
    Route::get('/profile',                     [ProfileApiController::class, 'show']);
    Route::put('/profile',                     [ProfileApiController::class, 'update']);
    Route::post('/profile/avatar',             [ProfileApiController::class, 'uploadAvatar']);
    Route::get('/profile/logs',                [ProfileApiController::class, 'logs']);          // ← ADDED
    Route::get('/profile/footprint/{spotId}',  [ProfileApiController::class, 'footprint']);     // ← ADDED
    Route::post('/spots/{id}/checkin',         [SpotApiController::class, 'checkIn']);
    Route::get('/visits',                      [VisitApiController::class, 'index']);
    Route::get('/visits/stats',                [VisitApiController::class, 'stats']);
    Route::post('/reviews',                    [ReviewApiController::class, 'store']);
    Route::put('/reviews/{id}',                [ReviewApiController::class, 'update']);
    Route::get('/reviews/mine',                [ReviewApiController::class, 'mine']);
    Route::delete('/reviews/{id}',             [ReviewApiController::class, 'destroy']);

    // ── Bookings ──────────────────────────────────────────────
    Route::post('/bookings',              [TouristBookingApiController::class, 'create']);
    Route::get('/bookings/mine',          [TouristBookingApiController::class, 'mine']);
    Route::post('/bookings/{id}/confirm', [TouristBookingApiController::class, 'confirm']);
    Route::post('/bookings/{id}/rate',    [TouristBookingApiController::class, 'rate']);
});

// ── Tour Guide ────────────────────────────────────────────────
Route::middleware(['auth:sanctum', 'api.role:tour_guide'])->group(function () {
    Route::get('/guide/profile',              [GuideApiController::class, 'profile']);
    Route::put('/guide/profile',              [GuideApiController::class, 'updateProfile']);
    Route::get('/guide/bookings',             [GuideApiController::class, 'bookings']);
    Route::put('/guide/bookings/{id}/status', [GuideApiController::class, 'updateBookingStatus']);
    Route::get('/guide/earnings/summary',     [GuideApiController::class, 'earningsSummary']);
    Route::get('/guide/earnings/history',     [GuideApiController::class, 'earningsHistory']);
    Route::get('/guide/ratings',              [GuideApiController::class, 'ratings']);
});

// ── Local Provider (DISABLED) ─────────────────────────────────
// Route::middleware(['auth:sanctum', 'api.role:local_provider'])->prefix('provider')->group(function () {
// ...
// });