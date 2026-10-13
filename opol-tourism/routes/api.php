<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthApiController;
use App\Http\Controllers\Api\SpotApiController;
use App\Http\Controllers\Api\CompanionController;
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
use App\Http\Controllers\Api\ServiceOnlyBookingController;
use App\Http\Controllers\Api\CustomBookingController;
use App\Http\Controllers\Api\Provider\ProviderApiController;

// ── Slideshow (public) ────────────────────────────────────────────────────────
Route::get('/auth/login-slides/web',    [SlideshowController::class, 'publicWebSlides']);
Route::get('/auth/login-slides/mobile', [SlideshowController::class, 'publicMobileSlides']);
// The landing page itself fetches the active track server-side (via
// LandingController::index(), same pattern as hero/highlights/terrain),
// so this isn't needed for that — kept here for any future mobile
// consumer, matching the two routes above.
Route::get('/landing/music', [SlideshowController::class, 'publicMusic']);

// ── Public Auth ───────────────────────────────────────────────────────────────
Route::prefix('auth')->group(function () {
    Route::post('/login',             [AuthApiController::class, 'login']);
    Route::post('/register',          [AuthApiController::class, 'register']);
    Route::post('/forgot-password',   [AuthApiController::class, 'forgotPassword']);
    Route::post('/reset-password',    [AuthApiController::class, 'resetPassword']);
    Route::post('/send-otp',          [AuthApiController::class, 'sendOtp']);
    Route::post('/verify-otp',        [AuthApiController::class, 'verifyOtp']);
    Route::post('/reset-password-otp',[AuthApiController::class, 'resetPasswordOtp']);
    Route::post('/approval-status',   [AuthApiController::class, 'approvalStatus']);
    Route::post('/resubmit',          [AuthApiController::class, 'resubmit']);
});

// ── Public ────────────────────────────────────────────────────────────────────
Route::get('/spots',         [SpotApiController::class, 'index']);
Route::get('/spots/{id}',    [SpotApiController::class, 'show']);
Route::get('/spots/{id}/reviews', [SpotApiController::class, 'reviews']);
Route::get('/categories',    [SpotApiController::class, 'categories']);
Route::get('/barangays',     [SpotApiController::class, 'barangays']);
Route::get('/products',      [ProductApiController::class, 'index']);
Route::get('/products/{id}', [ProductApiController::class, 'show']);
Route::get('/events',        [EventApiController::class, 'index']);
Route::get('/events/{id}',   [EventApiController::class, 'show']);
Route::get('/services',      [ServiceApiController::class, 'index']);
Route::get('/services/{id}', [ServiceApiController::class, 'show']);
Route::get('/services/{id}/reviews', [ServiceApiController::class, 'reviews']);
Route::get('/config',        fn() => response()->json(['mapbox_token' => env('MAPBOX_TOKEN')]));

// ── Public Guides & Packages ──────────────────────────────────────────────────
Route::get('/guides',                             [TouristBookingApiController::class, 'guides']);
Route::get('/guides/blocked-on-date',             [TouristBookingApiController::class, 'guidesBlockedOnDate']); // ← MOVE UP
Route::get('/guides/blocked-in-range',            [TouristBookingApiController::class, 'guidesBlockedInRange']);
Route::get('/guides/{guideId}/blocked-dates',     [TouristBookingApiController::class, 'guideBlockedDates']);
Route::get('/guides/{guideId}/reviews',           [TouristBookingApiController::class, 'guideReviews']);
Route::get('/packages',                           [TouristBookingApiController::class, 'packages']);
Route::get('/packages/{id}',                      [TouristBookingApiController::class, 'showPackage']);
// Range-wide date blocking for ONE package's own attractions — must come
// AFTER '/packages/{id}' is defined (no conflict here since this path has
// an extra literal segment, but kept in this position for readability:
// grouped with its sibling package routes rather than off on its own).
Route::get('/packages/{id}/blocked-dates-in-range', [TouristBookingApiController::class, 'packageBlockedDatesInRange']);

// ── PayMongo Webhook (public, no auth — PayMongo's servers call this) ────────
Route::post('/webhooks/paymongo', [TouristBookingApiController::class, 'handlePaymongoWebhook']);

// ── Authenticated (any role) ──────────────────────────────────────────────────
Route::middleware('auth:sanctum')->group(function () {

    // ── Broadcasting auth for Reverb private channels ─────────
    Route::post('/broadcasting/auth', function (\Illuminate\Http\Request $request) {
        return \Illuminate\Support\Facades\Broadcast::auth($request);
    });

    Route::post('/auth/logout',                      [AuthApiController::class, 'logout']);
    Route::get('/auth/me',                           [AuthApiController::class, 'me']);
    Route::post('/auth/change-password/otp',         [AuthApiController::class, 'changePasswordWithOtp']);
    Route::post('/auth/change-password/current',     [AuthApiController::class, 'changePasswordWithCurrent']);
    Route::post('/auth/change-password/first-login', [AuthApiController::class, 'changePasswordFirstLogin']);

    Route::get('/notifications',             [NotificationApiController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationApiController::class, 'unreadCount']);
    Route::post('/notifications/{id}/read',  [NotificationApiController::class, 'markRead']);
    Route::post('/notifications/read-all',   [NotificationApiController::class, 'markAllRead']);
    Route::delete('/notifications/{id}',     [NotificationApiController::class, 'destroy']);
    Route::delete('/notifications',          [NotificationApiController::class, 'destroyAll']);
});

// ── Tourist ───────────────────────────────────────────────────────────────────
Route::middleware(['auth:sanctum', 'api.role:tourist'])->group(function () {
    Route::get('/profile',                    [ProfileApiController::class, 'show']);
    Route::put('/profile',                    [ProfileApiController::class, 'update']);
    Route::post('/profile/avatar',            [ProfileApiController::class, 'uploadAvatar']);
    Route::get('/profile/logs',               [ProfileApiController::class, 'logs']);
    Route::get('/profile/footprint/{spotId}', [ProfileApiController::class, 'footprint']);
    Route::post('/spots/{id}/checkin',        [SpotApiController::class, 'checkIn']);

    // ── Saved companions & groups (persist across check-ins) ──
    // Backed by the 'companions' table (persons + named groups). Supports
    // create/edit/delete for both individual saved companions and groups.
    Route::get   ('/companions',      [CompanionController::class, 'index']);
    Route::post  ('/companions',      [CompanionController::class, 'store']);
    Route::put   ('/companions/{id}', [CompanionController::class, 'update']);
    Route::delete('/companions/{id}', [CompanionController::class, 'destroy']);

    // ── Event/Activity "Notify Me" subscriptions ──────────────
    // /events and /events/{id} themselves stay public (above) so
    // logged-out tourists can still browse — these two are the only
    // notify-related pieces that actually need a logged-in tourist,
    // since a subscription has to belong to someone.
    Route::get ('/events/notified-ids', [EventApiController::class, 'notifiedIds']);
    Route::post('/events/{id}/notify',  [EventApiController::class, 'toggleNotify']);

    Route::get('/visits',                     [VisitApiController::class, 'index']);
    Route::get('/visits/stats',               [VisitApiController::class, 'stats']);
    Route::post('/reviews',                   [ReviewApiController::class, 'store']);
    Route::put('/reviews/{id}',               [ReviewApiController::class, 'update']);
    Route::get('/reviews/mine',               [ReviewApiController::class, 'mine']);
    Route::delete('/reviews/{id}',            [ReviewApiController::class, 'destroy']);
    // Preview/reshuffle a random anonymous alias in the UI before
    // submitting — shared by both the spot-review and guide-rating forms.
    Route::get('/reviews/random-anonymous-name', [ReviewApiController::class, 'randomAnonymousName']);

    Route::get ('/bookings/mine',                 [TouristBookingApiController::class, 'mine']);
    Route::get ('/bookings/payment-history',      [TouristBookingApiController::class, 'paymentHistory']);
     // ── Package draft payment (no booking until paid) ──
    Route::post('/bookings/package/payment-link',  [TouristBookingApiController::class, 'createPackagePaymentLink']);
    Route::post('/bookings/package/confirm-draft', [TouristBookingApiController::class, 'confirmPackageDraft']);
    Route::get ('/bookings/package/recover-pending', [TouristBookingApiController::class, 'recoverPendingPackagePayments']);

    // ── Custom (multi-day) bookings — separate controller (see
    // CustomBookingController) so the date-range/per-day-itinerary/
    // guide-approval logic can evolve on its own without ever touching
    // TouristBookingApiController's own createCustom(), which used to
    // serve this same route under the old single-day flow. That old
    // method is left as-is in the shared controller (unused now, no
    // route points to it), but is intentionally not modified or
    // removed. ──
    Route::post('/bookings/custom',                    [CustomBookingController::class, 'store']);
    Route::get ('/bookings/custom/available-guides',   [CustomBookingController::class, 'availableGuides']);
    Route::get ('/bookings/custom/itinerary-rate',      [CustomBookingController::class, 'getItineraryRate']);
    Route::get ('/bookings/custom/attraction-blocked-dates', [CustomBookingController::class, 'attractionBlockedDatesInRange']);
    Route::get ('/bookings/custom/service-blocked-dates',    [CustomBookingController::class, 'serviceBlockedDatesInRange']);
    Route::post('/bookings/custom/{id}/remove-service', [CustomBookingController::class, 'removeService']);
    Route::post('/bookings/custom/{id}/resubmit-service', [CustomBookingController::class, 'resubmitService']);
    Route::post('/bookings/custom/{id}/change-guide',     [CustomBookingController::class, 'changeGuide']);
    Route::post('/bookings/custom/{id}/cancel',           [CustomBookingController::class, 'cancel']);
    Route::post('/bookings/custom/{id}/add-service',      [CustomBookingController::class, 'addService']);
    Route::post('/bookings/custom/{id}/rate-services',    [CustomBookingController::class, 'rateServices']);
    Route::post('/bookings/custom/{id}/payment-link',  [CustomBookingController::class, 'createPaymentLink']);
    Route::post('/bookings/custom/{id}/check-payment', [CustomBookingController::class, 'checkPaymentStatus']);

    // ── service_only bookings — fully separate controller (see
    // ServiceOnlyBookingController) so its 20%-downpayment payment
    // methods below can never affect package/custom's own payment
    // routes, which stay pointed at TouristBookingApiController exactly
    // as before. ──
    Route::post('/bookings/service-only',                       [ServiceOnlyBookingController::class, 'store']);
    Route::post('/bookings/service-only/check-availability',    [ServiceOnlyBookingController::class, 'checkAvailability']);
    Route::post('/bookings/service-only/check-availability-range', [ServiceOnlyBookingController::class, 'checkAvailabilityRange']);
    Route::post('/bookings/service-only/check-period-availability', [ServiceOnlyBookingController::class, 'checkPeriodAvailability']);
    Route::post('/bookings/service-only/{id}/payment-link',     [ServiceOnlyBookingController::class, 'createPaymentLink']);
    Route::post('/bookings/service-only/{id}/check-payment',    [ServiceOnlyBookingController::class, 'checkPaymentStatus']);
    Route::post('/bookings/service-only/{id}/confirm-payment',  [ServiceOnlyBookingController::class, 'confirmPayment']);
    Route::post('/bookings/service-only/{id}/rate',              [ServiceOnlyBookingController::class, 'rate']);
    Route::post('/bookings/service-only/{id}/resubmit-service',  [ServiceOnlyBookingController::class, 'resubmitService']);
    Route::post('/bookings/service-only/{id}/remove-service',    [ServiceOnlyBookingController::class, 'removeService']);
    Route::post('/bookings/service-only/{id}/cancel',             [ServiceOnlyBookingController::class, 'cancel']);

    Route::post('/bookings/{id}/confirm',         [TouristBookingApiController::class, 'confirm']);
    Route::post('/bookings/{id}/confirm-payment', [TouristBookingApiController::class, 'confirmPayment']);
    Route::post('/bookings/{id}/rate',            [TouristBookingApiController::class, 'rate']);
    Route::post('/bookings/{id}/resubmit',        [TouristBookingApiController::class, 'resubmit']);
    Route::post('/bookings/{id}/payment-link',  [TouristBookingApiController::class, 'createPaymentLink']);
    Route::post('/bookings/{id}/check-payment', [TouristBookingApiController::class, 'checkPaymentStatus']);
   
});

// ── Tour Guide ────────────────────────────────────────────────────────────────
Route::middleware(['auth:sanctum', 'api.role:tour_guide'])->group(function () {
    Route::get('/guide/profile',              [GuideApiController::class, 'profile']);
    Route::put('/guide/profile',              [GuideApiController::class, 'updateProfile']);
    Route::post('/guide/avatar',              [GuideApiController::class, 'uploadAvatar']);
    Route::get('/guide/bookings',             [GuideApiController::class, 'bookings']);
    Route::get('/guide/earnings',             [GuideApiController::class, 'earnings']);
    Route::put('/guide/bookings/{id}/status', [GuideApiController::class, 'updateBookingStatus']);
    Route::get('/guide/earnings/summary',     [GuideApiController::class, 'earningsSummary']);
    Route::get('/guide/earnings/history',     [GuideApiController::class, 'earningsHistory']);
    Route::get('/guide/ratings',              [GuideApiController::class, 'ratings']);
    Route::get('/guide/availability',         [GuideApiController::class, 'availability']);
    Route::post('/guide/availability',        [GuideApiController::class, 'setAvailability']);
});

// ── Local Provider ────────────────────────────────────────────────────────────
Route::middleware(['auth:sanctum', 'api.role:local_provider'])->prefix('provider')->group(function () {
    Route::put ('/profile',        [ProviderApiController::class, 'updateProfile']);
    Route::post('/profile/avatar', [ProviderApiController::class, 'uploadAvatar']);
    Route::get('/stats',           [ProviderApiController::class, 'stats']);
    Route::get('/earnings',        [ProviderApiController::class, 'earnings']);
    Route::get('/categories',      [ProviderApiController::class, 'categories']);

    Route::get   ('/services',                       [ProviderApiController::class, 'myServices']);
    Route::post  ('/services',                       [ProviderApiController::class, 'storeService']);
    Route::get   ('/services/archived',              [ProviderApiController::class, 'archivedServices']);
    Route::get   ('/services/{id}',                  [ProviderApiController::class, 'showService']);
    Route::match (['put', 'post'], '/services/{id}', [ProviderApiController::class, 'updateService']);
    Route::patch ('/services/{id}/archive',          [ProviderApiController::class, 'archiveService']);
    Route::patch ('/services/{id}/restore',          [ProviderApiController::class, 'restoreService']);

    Route::get('/bookings',             [ProviderApiController::class, 'myBookings']);
    Route::put('/bookings/{id}/status', [ProviderApiController::class, 'updateBookingStatus']);

    Route::get ('/services/{serviceId}/availability',  [ProviderApiController::class, 'getServiceAvailability']);
    Route::post('/services/{serviceId}/availability',  [ProviderApiController::class, 'setServiceAvailability']);
});