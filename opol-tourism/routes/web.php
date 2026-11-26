<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\LandingPage\LandingController;
use App\Http\Controllers\Admin\AdminSpotsController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\MapController as AdminMapController;
use App\Http\Controllers\Admin\TourGuideController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\BarangayStaff\DashboardController as BarangayDashboardController;
use App\Http\Controllers\BarangayStaff\ListingController;
use App\Http\Controllers\BarangayStaff\ApprovalController;
use App\Http\Controllers\BarangayStaff\MapController as BarangayMapController;
use App\Http\Controllers\BarangayStaff\CategoryController;
use App\Http\Controllers\BarangayStaff\BookingController as BarangayBookingController;
use App\Http\Controllers\Admin\SlideshowController;

// ── Root ──────────────────────────────────────────────────────
Route::get('/', [LandingController::class, 'index']);
// Public barangay page (plural path: /barangay/* is the staff area)
Route::get('/barangays/{slug}', [LandingController::class, 'barangay'])->name('landing.barangay');
Route::get('/news', [LandingController::class, 'news'])->name('landing.news');
Route::get('/news/{id}', [LandingController::class, 'newsShow'])->name('landing.news.show');

// ── Range-capable video streaming for landing page uploads ────
// Serves uploaded videos (highlights, hero, section backgrounds) with
// HTTP Range support so the browser can read the duration and seek.
// buildUrl() in SlideshowController and $videoUrl in the landing page
// both point uploaded videos at /media/<path>, so this route MUST
// exist or every uploaded video 404s (and shows 0:00).
// Public on purpose: the landing page is public. Restricted to the
// landing upload folders and video extensions only.
Route::get('/media/{path}', function (string $path) {
    if (!preg_match('#^(landing-highlights|landing-hero|landing-sections)/#', $path)) {
        abort(404, 'media route: folder not allowed -> ' . $path);
    }
    if (str_contains($path, '..')) {
        abort(404, 'media route: invalid path');
    }
    if (!preg_match('/\.(mp4|webm|mov|m4v)$/i', $path)) {
        abort(404, 'media route: not a video extension -> ' . $path);
    }

    $disk = \Illuminate\Support\Facades\Storage::disk('public');
    if (!$disk->exists($path)) {
        abort(404, 'media route: file missing on disk -> ' . $disk->path($path));
    }

    return response()->file($disk->path($path), [
        'Accept-Ranges' => 'bytes',
        'Cache-Control' => 'public, max-age=3600',
    ]);
})->where('path', '.*')->name('media.stream');

// ── Public event check-in (reached by scanning a QR with the phone's
//    plain camera — no login, no app involved) ──────────────────
Route::get('/events/checkin/{id}',  [\App\Http\Controllers\EventCheckinController::class, 'show'])->name('events.checkin.show');
Route::post('/events/checkin/{id}', [\App\Http\Controllers\EventCheckinController::class, 'store'])->name('events.checkin.store');

// ── Auth (guests only) ────────────────────────────────────────
Route::middleware('guest')->group(function () {
    Route::get('/login',                  [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login',                 [AuthController::class, 'login']);
    Route::get('/register',               [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register',              [AuthController::class, 'register']);
    Route::get('/forgot-password',        [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password',       [AuthController::class, 'sendResetLink'])->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password',        [AuthController::class, 'resetPassword'])->name('password.update');
});

Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// ── Change Password (First Login) ─────────────────────────────
Route::middleware('auth')->group(function () {
    Route::get('/change-password',  [\App\Http\Controllers\PasswordChangeController::class, 'showForm'])->name('password.change.form');
    Route::post('/change-password', [\App\Http\Controllers\PasswordChangeController::class, 'update'])->name('password.change.update');
});

// ── Debug (remove in production) ──────────────────────────────
Route::get('/debug-role', function () {
    return response()->json([
        'user'      => auth()->user(),
        'role'      => auth()->user()->role ?? 'NULL',
        'is_active' => auth()->user()->is_active ?? 'NULL',
    ]);
})->middleware('auth');

// ============================================================
// ADMIN ROUTES  (/admin/*)
// ============================================================

Route::middleware(['auth', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {

    Route::get('/dashboard',        [AdminDashboardController::class, 'adminDashboard'])->name('dashboard');
    Route::get('/dashboard/filter', [AdminDashboardController::class, 'filterData'])->name('dashboard.filter');
    // "View all" modal on the dashboard's Recent Visits (paginated + searchable + filterable)
    Route::get('/dashboard/visits', [AdminDashboardController::class, 'visitsList'])->name('dashboard.visits');
    Route::get('/dashboard/insights', [AdminDashboardController::class, 'insights'])->name('dashboard.insights');
    Route::get('/settings',         [AdminDashboardController::class, 'settings'])->name('settings');
    Route::put('/settings',         [AdminDashboardController::class, 'updateSettings'])->name('settings.update');
    Route::get('/logs',             [AdminDashboardController::class, 'activityLogs'])->name('logs');
    Route::get('/analytics',        [AdminDashboardController::class, 'analytics'])->name('analytics');

    Route::get('/map', [AdminMapController::class, 'index'])->name('map.index');

    // ── Historical Monthly Stats ──────────────────────────
    Route::prefix('historical-stats')->name('historical-stats.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\HistoricalStatsController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\Admin\HistoricalStatsController::class, 'store'])->name('store');
        Route::get('/monthly', [\App\Http\Controllers\Admin\HistoricalStatsController::class, 'monthlyBreakdown'])->name('monthly');
        Route::get('/yearly', [\App\Http\Controllers\Admin\HistoricalStatsController::class, 'yearlyTotals'])->name('yearly');
    });

    // ── Tour Guide Bookings (standalone controller) ─────────────
    Route::prefix('tour-guide-bookings')->name('tour-guide-bookings.')->group(function () {
        Route::get   ('/',               [\App\Http\Controllers\Admin\TourGuideBookingController::class, 'index'])        ->name('index');
        Route::get   ('/blocked-guides', [\App\Http\Controllers\Admin\TourGuideBookingController::class, 'blockedGuidesForDate']) ->name('blocked-guides');
        // Payment Issues: paid packages that could not become a booking (guide taken)
        Route::post  ('/payment-issues/{id}/reassign', [\App\Http\Controllers\Admin\TourGuideBookingController::class, 'reassignPaymentIssue']) ->name('payment-issues.reassign');
        Route::post  ('/payment-issues/{id}/resolve',  [\App\Http\Controllers\Admin\TourGuideBookingController::class, 'resolvePaymentIssue'])  ->name('payment-issues.resolve');
        Route::post  ('/{id}/status',    [\App\Http\Controllers\Admin\TourGuideBookingController::class, 'updateStatus']) ->name('status');
        // Approve/reject ONE add-on service of a custom tour on its provider's behalf
        Route::post  ('/{id}/service-status', [\App\Http\Controllers\Admin\TourGuideBookingController::class, 'updateServiceStatus']) ->name('service-status');
        Route::post  ('/{id}/reassign',  [\App\Http\Controllers\Admin\TourGuideBookingController::class, 'reassign'])     ->name('reassign');
        Route::post  ('/{id}/archive',   [\App\Http\Controllers\Admin\TourGuideBookingController::class, 'archive'])      ->name('archive');
        Route::post  ('/{id}/unarchive', [\App\Http\Controllers\Admin\TourGuideBookingController::class, 'unarchive'])    ->name('unarchive');
        // Admin-configurable per-day rate for a Custom Tour's own
        // itinerary (guide's time + attraction-visiting service, one
        // flat daily charge) — powers the "Set Custom Tour Daily Rate"
        // button/modal at the top of this same bookings list.
        Route::post  ('/custom-tour-rate', [\App\Http\Controllers\Admin\TourGuideBookingController::class, 'updateCustomTourRate']) ->name('custom-tour-rate.update');
    });

    // ── Tourist Spots ─────────────────────────────────────────
    Route::get('/spots/check-name',           [AdminSpotsController::class, 'checkName'])->name('spots.checkName');
    Route::get('/spots',                      [AdminSpotsController::class, 'index'])->name('spots.index');
    Route::get('/spots/archived',             [AdminSpotsController::class, 'archived'])->name('spots.archived');
    Route::get('/spots/create',               [AdminSpotsController::class, 'create'])->name('spots.create');
    Route::post('/spots',                     [AdminSpotsController::class, 'store'])->name('spots.store');
    Route::get('/spots/{id}',                 [AdminSpotsController::class, 'show'])->name('spots.show');
    Route::get('/spots/{id}/edit',            [AdminSpotsController::class, 'edit'])->name('spots.edit');
    Route::put('/spots/{id}',                 [AdminSpotsController::class, 'update'])->name('spots.update');
    Route::delete('/spots/{id}/archive',      [AdminSpotsController::class, 'archive'])->name('spots.archive');
    Route::put('/spots/{id}/restore',         [AdminSpotsController::class, 'restore'])->name('spots.restore');
    Route::delete('/spots/{id}/force-delete', [AdminSpotsController::class, 'forceDelete'])->name('spots.forceDelete');
    Route::get('/spots/{id}/download-qr',     [AdminSpotsController::class, 'downloadQR'])->name('spots.downloadQR');
    Route::post('/spots/{id}/regenerate-qr',  [AdminSpotsController::class, 'regenerateQR'])->name('spots.regenerateQR');
    // ── Blocked Dates (per-attraction date/weekday blocking) ──
    // Grouped here with the other spots.* routes since these operate on
    // one spot's own sub-resource, same convention as regenerate-qr above.
    // Powers the calendar section on spots_edit.blade.php and, via
    // Package::isAvailableOnDate(), any package that includes this spot.
    Route::post('/spots/{id}/blocked-dates',                    [AdminSpotsController::class, 'storeBlockedDate'])->name('spots.blocked-dates.store');
    Route::delete('/spots/{id}/blocked-dates/{blockedDateId}',  [AdminSpotsController::class, 'destroyBlockedDate'])->name('spots.blocked-dates.destroy');

    // ── Reviews (admin takedown of offensive reviews) ─────────
    // Soft-archives a single review belonging to this spot. Used by the
    // trash icon in _reviews_list.blade.php and the Delete button in the
    // review detail modal on show.blade.php. Resolves to the route name
    // admin.spots.reviews.destroy (the 'admin.' prefix comes from the group).
    Route::delete('/spots/{id}/reviews/{reviewId}',             [AdminSpotsController::class, 'destroyReview'])->name('spots.reviews.destroy');

    Route::post('/amenities',                 [AdminSpotsController::class, 'storeAmenity'])->name('amenities.store');
    Route::post('/activities',                [AdminSpotsController::class, 'storeActivity'])->name('activities.store');

    // ── User Management ───────────────────────────────────────
    Route::prefix('users')->name('users.')->group(function () {
        Route::get('/',                       [AdminUserController::class, 'index'])->name('index');
        Route::post('/',                      [AdminUserController::class, 'store'])->name('store');
        Route::get('/archived',               [AdminUserController::class, 'archived'])->name('archived');
        Route::put('/{user}',                 [AdminUserController::class, 'update'])->name('update');
        Route::post('/{user}/toggle',         [AdminUserController::class, 'toggle'])->name('toggle');
        Route::post('/{user}/archive',        [AdminUserController::class, 'archive'])->name('archive');
        Route::post('/{user}/restore',        [AdminUserController::class, 'restore'])->name('restore');
        Route::delete('/{user}',              [AdminUserController::class, 'destroy'])->name('destroy');
        Route::post('/{user}/reset-password', [AdminUserController::class, 'resetPassword'])->name('resetPassword');
        // Clears a user's login lock (3 wrong passwords) — works for the mobile app and the web login
        Route::post('/{user}/clear-lock',     [AdminUserController::class, 'clearLock'])->name('clearLock');
    });

    // ── Tour Guides & Packages ────────────────────────────────
    Route::prefix('tour-guides')->name('tourguides.')->group(function () {
        Route::get('/packages',                [TourGuideController::class, 'packages'])->name('packages');
        Route::post('/packages',               [TourGuideController::class, 'storePackage'])->name('packages.store');
        Route::put('/packages/{id}',           [TourGuideController::class, 'updatePackage'])->name('packages.update');
        Route::delete('/packages/{id}',        [TourGuideController::class, 'archivePackage'])->name('packages.archive');
        Route::post('/packages/{id}/restore',  [TourGuideController::class, 'restorePackage'])->name('packages.restore');
        Route::get('/guides-json',             [TourGuideController::class, 'guidesJson'])->name('guides.json');
        Route::get('/guides-json/{id}',        [TourGuideController::class, 'guideDetailJson'])->name('guides.detail');
        // NEW: paginated + searchable ratings/bookings for the guide
        // detail modal — previously guideDetailJson() returned
        // everything unpaginated (capped at 10 ratings / 20 bookings),
        // these two now serve each list independently.
        Route::get('/guides-json/{id}/ratings',  [TourGuideController::class, 'guideRatingsJson'])->name('guides.ratings');
        Route::get('/guides-json/{id}/bookings', [TourGuideController::class, 'guideBookingsJson'])->name('guides.bookings');
        // NEW: these two were missing entirely — ratings.blade.php had
        // no GET route pointing to TourGuideController::ratings() at
        // all, meaning this page was unreachable by URL before now.
        // destroy is the new delete action from this session.
        Route::get('/ratings',                 [TourGuideController::class, 'ratings'])->name('ratings');
        Route::delete('/ratings/{id}',         [TourGuideController::class, 'destroyRating'])->name('ratings.destroy');
    });

    // ── Reports ───────────────────────────────────────────────
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/',                        [ReportController::class, 'index'])->name('index');
        Route::get('/saved',                   [ReportController::class, 'savedReports'])->name('saved');
        Route::delete('/saved/{id}',           [ReportController::class, 'deleteReport'])->name('saved.delete');
        Route::get('/saved/{id}/download',     [ReportController::class, 'downloadSaved'])->name('saved.download');
        Route::get('/saved/{id}/preview-excel', [ReportController::class, 'previewSavedExcel'])->name('saved.preview-excel');
        Route::get('/export-combined',         [ReportController::class, 'exportCombined'])->name('export-combined');
        Route::get('/visitors',                [ReportController::class, 'visitors'])->name('visitors');
        Route::get('/visitors/export',         [ReportController::class, 'exportVisitors'])->name('visitors.export');
        Route::get('/spots',                   [ReportController::class, 'spots'])->name('spots');
        Route::get('/spots/export',            [ReportController::class, 'exportSpots'])->name('spots.export');
        Route::get('/demographics',            [ReportController::class, 'demographics'])->name('demographics');
        Route::get('/demographics/export',     [ReportController::class, 'exportDemographics'])->name('demographics.export');
        Route::get('/bookings',                [ReportController::class, 'bookings'])->name('bookings');
        Route::get('/bookings/export',         [ReportController::class, 'exportBookings'])->name('bookings.export');
    });

    // ── Content Manager (login slideshows + landing page highlights) ──
    // IMPORTANT: Hero, Terrain, and section-background routes are all
    // defined BEFORE the wildcard '/{id}' route below. Laravel matches
    // routes in definition order — if '/{id}' came first, a request to
    // e.g. '/slideshow/hero' would be matched by it FIRST, treating the
    // literal word "hero" as the {id} parameter and routing to update()
    // instead of updateHero(). This exact bug caused "The platform field
    // is required" errors when saving the Hero section — update()
    // requires platform, updateHero() doesn't, but the wrong method was
    // being hit before either validation ran.
    Route::put('/slideshow/hero',            [SlideshowController::class, 'updateHero'])->name('slideshow.hero.update');
    Route::put('/slideshow/terrain/{id}',    [SlideshowController::class, 'updateTerrainCard'])->name('slideshow.terrain.update');
    // Optional text-only/photo/video background for About, Highlights,
    // Spots, and Get the App — {section} is one of about|highlights|
    // spots|get-app, validated inside updateSectionMedia() itself.
    Route::put('/slideshow/section/{section}', [SlideshowController::class, 'updateSectionMedia'])->name('slideshow.section.update');
    // Media library — reuse or permanently delete a previously-uploaded
    // file for any of the 5 media contexts (hero + the 4 sections above).
    Route::put('/slideshow/media/{context}/{assetId}/use', [SlideshowController::class, 'useLibraryAsset'])->name('slideshow.media.use');
    Route::delete('/slideshow/media/{context}/{assetId}', [SlideshowController::class, 'deleteLibraryAsset'])->name('slideshow.media.delete');
    // Drives the QR code shown in the "Get the App" band — grouped
    // here with the other specific slideshow routes, same reasoning as
    // the comment above (must come before the '/{id}' wildcard further
    // down, even though POST/PUT method differences happen to make an
    // actual collision unlikely here — keeping this consistent with the
    // established convention rather than relying on that).
    Route::post('/slideshow/app-download-url', [SlideshowController::class, 'updateAppDownloadUrl'])->name('slideshow.appDownloadUrl');
    Route::post('/slideshow/support-contact', [SlideshowController::class, 'updateSupportContact'])->name('slideshow.supportContact');

    Route::prefix('slideshow')->name('slideshow.')->group(function () {
        Route::get('/',             [SlideshowController::class, 'index'])->name('index');
        Route::post('/',            [SlideshowController::class, 'store'])->name('store');
        Route::put('/{id}',         [SlideshowController::class, 'update'])->name('update');
        Route::post('/{id}/toggle', [SlideshowController::class, 'toggle'])->name('toggle');
        Route::post('/reorder',     [SlideshowController::class, 'reorder'])->name('reorder');
        Route::delete('/{id}',      [SlideshowController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('slideshow/highlights')->name('slideshow.highlights.')->group(function () {
        Route::post('/',            [SlideshowController::class, 'storeHighlight'])->name('store');
        Route::put('/{id}',         [SlideshowController::class, 'updateHighlight'])->name('update');
        Route::post('/{id}/toggle', [SlideshowController::class, 'toggleHighlight'])->name('toggle');
        Route::post('/reorder',     [SlideshowController::class, 'reorderHighlights'])->name('reorder');
        Route::delete('/{id}',      [SlideshowController::class, 'destroyHighlight'])->name('destroy');
    });

    // ── Background Music — shares landing_highlights (section='music')
    // with Highlights above, but the "activate" action is deliberately
    // its own endpoint (setActiveMusic), not a reused toggle — a track
    // going active must also deactivate every OTHER music row in the
    // same request, which a plain is_active toggle has no way to do.
    Route::prefix('slideshow/music')->name('slideshow.music.')->group(function () {
        Route::post('/',              [SlideshowController::class, 'storeMusic'])->name('store');
        Route::put('/{id}',           [SlideshowController::class, 'updateMusic'])->name('update');
        Route::post('/{id}/activate', [SlideshowController::class, 'setActiveMusic'])->name('activate');
        Route::post('/deactivate',    [SlideshowController::class, 'deactivateMusic'])->name('deactivate');
        Route::delete('/{id}',        [SlideshowController::class, 'destroyMusic'])->name('destroy');
    });

    // ── News — stories for the landing News section + /news pages
    // (landing_highlights, section='news'). Literal prefix, so no
    // conflict with the wildcard slideshow routes above.
    Route::prefix('slideshow/news')->name('slideshow.news.')->group(function () {
        Route::post('/',            [SlideshowController::class, 'storeNews'])->name('store');
        Route::put('/{id}',         [SlideshowController::class, 'updateNews'])->name('update');
        Route::put('/{id}/toggle',  [SlideshowController::class, 'toggleNews'])->name('toggle');
        Route::delete('/{id}',      [SlideshowController::class, 'destroyNews'])->name('destroy');
    });

    // ── Events & Activities ────────────────────────────────────
    // Same specific-before-wildcard discipline as Content Manager above:
    // '/events/archived' and '/events/{id}/...' action routes are all
    // literal/suffixed, so no route-ordering conflict risk here — but
    // kept in this same explicit style regardless for consistency.
    Route::prefix('events')->name('events.')->group(function () {
        Route::get('/',                    [\App\Http\Controllers\Admin\EventController::class, 'index'])->name('index');
        Route::post('/',                   [\App\Http\Controllers\Admin\EventController::class, 'store'])->name('store');
        Route::post('/toggle-device-lock', [\App\Http\Controllers\Admin\EventController::class, 'toggleDeviceLock'])->name('toggleDeviceLock');
        Route::get('/{id}',                [\App\Http\Controllers\Admin\EventController::class, 'show'])->name('show');
        Route::put('/{id}',                [\App\Http\Controllers\Admin\EventController::class, 'update'])->name('update');
        Route::post('/{id}/archive',       [\App\Http\Controllers\Admin\EventController::class, 'archive'])->name('archive');
        Route::post('/{id}/restore',       [\App\Http\Controllers\Admin\EventController::class, 'restore'])->name('restore');
        Route::post('/{id}/regenerate-qr', [\App\Http\Controllers\Admin\EventController::class, 'regenerateQR'])->name('regenerateQR');
    });
});

// ============================================================
// BARANGAY STAFF ROUTES  (/barangay/*)
// ============================================================

Route::middleware(['auth', 'role:barangay_staff'])
    ->prefix('barangay')
    ->name('barangay.')
    ->group(function () {

    Route::get('/dashboard', [BarangayDashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/filter', [BarangayDashboardController::class, 'filterData'])->name('dashboard.filter');
    Route::get('/dashboard/insights', [BarangayDashboardController::class, 'insights'])->name('dashboard.insights');
    // "View all" modal on the dashboard's Recent Visits (this barangay only)
    Route::get('/dashboard/visits', [BarangayDashboardController::class, 'visitsList'])->name('dashboard.visits');
    Route::get('/map',       [BarangayMapController::class, 'index'])->name('map.index');

    // ── Bookings Monitor (read-only) ───────────────────────────
    Route::get('/bookings', [BarangayBookingController::class, 'index'])->name('bookings.index');

    // ── Listings ──────────────────────────────────────────────
    Route::get('/listings', [ListingController::class, 'index'])->name('listings.index');

    // NEW: service detail page (ratings/reviews + recent bookings) — GET
    // on the same '/services/{id}' path as the PUT below is fine,
    // Laravel routes by method+path together.
    Route::get('/services/{id}',                 [ListingController::class, 'showService'])          ->name('services.show');
    Route::put('/services/{id}',                 [ListingController::class, 'updateService'])       ->name('services.update');
    Route::post('/services/{id}/toggle',         [ListingController::class, 'toggleService'])       ->name('services.toggle');
    Route::delete('/services/{id}',              [ListingController::class, 'destroyService'])      ->name('services.destroy');
    Route::patch('/services/{id}/restore',       [ListingController::class, 'restoreService'])      ->name('services.restore');
    Route::delete('/services/{id}/force-delete', [ListingController::class, 'forceDeleteService'])  ->name('services.forceDelete');
    // NEW: takedown of an offensive service rating — same purpose as
    // admin.spots.reviews.destroy, but a genuine hard delete rather
    // than a soft-archive (see ListingController::destroyServiceReview()).
    Route::delete('/services/{id}/reviews/{reviewId}', [ListingController::class, 'destroyServiceReview']) ->name('services.reviews.destroy');

    Route::post('/products',                     [ListingController::class, 'storeProduct'])        ->name('products.store');
    Route::put('/products/{id}',                 [ListingController::class, 'updateProduct'])       ->name('products.update');
    Route::post('/products/{id}/toggle',         [ListingController::class, 'toggleProduct'])       ->name('products.toggle');
    Route::delete('/products/{id}',              [ListingController::class, 'destroyProduct'])      ->name('products.destroy');
    Route::patch('/products/{id}/restore',       [ListingController::class, 'restoreProduct'])      ->name('products.restore');
    Route::delete('/products/{id}/force-delete', [ListingController::class, 'forceDeleteProduct'])  ->name('products.forceDelete');

    // ── Approvals ─────────────────────────────────────────────
    Route::get('/approvals', [ApprovalController::class, 'index'])->name('approvals.index');

    Route::patch('/approvals/accounts/{id}/approve', [ApprovalController::class, 'approve'])        ->name('approvals.accounts.approve');
    Route::patch('/approvals/accounts/{id}/reject',  [ApprovalController::class, 'reject'])         ->name('approvals.accounts.reject');
    Route::patch('/approvals/accounts/{id}/archive', [ApprovalController::class, 'archiveAccount']) ->name('approvals.accounts.archive');
    Route::patch('/approvals/accounts/{id}/restore', [ApprovalController::class, 'restoreAccount']) ->name('approvals.accounts.restore');

    // Service credential approvals — segregated from account approval
    // above (Service::status, not User::approval_status). Only ever
    // meaningful for transportation services; enforced in the
    // controller itself, not here.
    Route::patch('/approvals/services/{id}/approve', [ApprovalController::class, 'approveService']) ->name('approvals.services.approve');
    Route::patch('/approvals/services/{id}/reject',  [ApprovalController::class, 'rejectService'])   ->name('approvals.services.reject');

    // ── Categories ────────────────────────────────────────────
    Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
});