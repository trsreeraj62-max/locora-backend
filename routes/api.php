<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AdminDashboardController;
use App\Http\Controllers\Api\AdminVerificationController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ContributionController;
use App\Http\Controllers\Api\EssentialServiceController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\GalleryController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PlaceController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\SavedPlaceController;
use App\Http\Controllers\Api\TripController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\VisitConfirmationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Health Check
|--------------------------------------------------------------------------
*/
Route::get('/declaration', [AuthController::class, 'declaration']);

Route::get('/health', function () {
    return response()->json([
        'success' => true,
        'message' => 'LOCORA API is working!',
        'roles' => ['visitor', 'contributor', 'admin'],
    ]);
});

/*
|--------------------------------------------------------------------------
| Authentication (Sanctum Bearer Tokens)
|--------------------------------------------------------------------------
*/
Route::prefix('auth')->group(function () {
    Route::middleware('throttle:auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);
    });

    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
    });
});

/*
|--------------------------------------------------------------------------
| Public Browsing Endpoints (rate-limited)
|--------------------------------------------------------------------------
*/
Route::middleware('throttle:api')->group(function () {
    // Kerala-wide Geographic Hierarchy (14 districts -> LSGs/towns/localities)
    Route::get('/locations/districts', [LocationController::class, 'districts']);
    Route::get('/locations/localities', [LocationController::class, 'localities']);

    // Categories
    Route::get('/categories', [CategoryController::class, 'index']);

    // Places & Map Search
    Route::get('/places/map', [PlaceController::class, 'mapMarkers']);
    Route::get('/places', [PlaceController::class, 'index']);
    Route::get('/places/{place}', [PlaceController::class, 'show']);
    Route::get('/places/{place}/reviews', [ReviewController::class, 'index']);

    // Events
    Route::get('/events', [EventController::class, 'index']);
    Route::get('/events/{event}', [EventController::class, 'show']);

    // Community Photo Gallery (approved photos only)
    Route::get('/gallery', [GalleryController::class, 'index']);
});

// Nearby Essential Services & Manual Location Search/Routing (rate-limited & cached)
Route::middleware('throttle:essential-services')->group(function () {
    Route::get('/essential-services', [EssentialServiceController::class, 'index']);
    Route::get('/location/search', [LocationController::class, 'search']);
    Route::post('/location/trip-route', [LocationController::class, 'tripRoute']);
});

/*
|--------------------------------------------------------------------------
| Authenticated User Endpoints (visitor, contributor, admin)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {
    Route::get('/user', [AuthController::class, 'me']);

    // Profile
    Route::prefix('profile')->group(function () {
        Route::get('/', [ProfileController::class, 'show']);
        Route::put('/', [ProfileController::class, 'update']);
        Route::put('/password', [ProfileController::class, 'updatePassword']);
        Route::post('/avatar', [ProfileController::class, 'uploadAvatar']);
    });

    // Visits & Reviews
    Route::get('/visits', [VisitConfirmationController::class, 'index']);
    Route::post('/places/{place}/visits', [VisitConfirmationController::class, 'store']);
    Route::post('/places/{place}/reviews', [ReviewController::class, 'store']);
    Route::put('/reviews/{review}', [ReviewController::class, 'update']);
    Route::delete('/reviews/{review}', [ReviewController::class, 'destroy']);

    // Saved Places
    Route::get('/saved-places', [SavedPlaceController::class, 'index']);
    Route::post('/saved-places', [SavedPlaceController::class, 'store']);
    Route::delete('/saved-places/{id}', [SavedPlaceController::class, 'destroy']);

    // Trip Planner
    Route::prefix('trips')->group(function () {
        Route::get('/', [TripController::class, 'index']);
        Route::post('/', [TripController::class, 'store']);
        Route::get('/{trip}', [TripController::class, 'show']);
        Route::put('/{trip}', [TripController::class, 'update']);
        Route::delete('/{trip}', [TripController::class, 'destroy']);
        Route::post('/{trip}/places', [TripController::class, 'addPlace']);
        Route::patch('/{trip}/places/reorder', [TripController::class, 'reorderPlaces']);
        Route::delete('/{trip}/places/{placeId}', [TripController::class, 'removePlace']);
        Route::get('/{trip}/export', [TripController::class, 'export']);
    });

    // Content & Photo Reports
    Route::post('/reports', [ReportController::class, 'store']);

    // Incorrect Location Reporting (strictly rate-limited)
    Route::middleware('throttle:location-reports')->group(function () {
        Route::post('/places/{place}/report-location', [ReportController::class, 'storeLocationReport']);
    });
    Route::get('/my-location-reports', [ReportController::class, 'myLocationReports']);

    // Notifications
    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index']);
        Route::patch('/read-all', [NotificationController::class, 'markAllRead']);
        Route::patch('/{notification}/read', [NotificationController::class, 'markRead']);
    });

    /*
    |----------------------------------------------------------------------
    | Local Contributor Endpoints (contributor, admin)
    |----------------------------------------------------------------------
    */
    Route::middleware('role:contributor,admin')->group(function () {
        // Places & Business submissions (max 3 photos per submission)
        Route::post('/places', [PlaceController::class, 'store']);
        Route::put('/places/{place}', [PlaceController::class, 'update']);
        Route::delete('/places/{place}', [PlaceController::class, 'destroy']);
        Route::post('/places/{place}/images', [PlaceController::class, 'uploadImages']);
        Route::delete('/places/{place}/images/{image}', [PlaceController::class, 'deleteImage']);
        Route::post('/places/{place}/evidence', [PlaceController::class, 'storeEvidence']);

        // Events submission & editing
        Route::post('/events', [EventController::class, 'store']);
        Route::put('/events/{event}', [EventController::class, 'update']);
        Route::delete('/events/{event}', [EventController::class, 'destroy']);

        // Community Photo Gallery contributions
        Route::post('/gallery', [GalleryController::class, 'store']);
        Route::get('/my-gallery', [GalleryController::class, 'myPhotos']);
        Route::delete('/gallery/{image}', [GalleryController::class, 'destroy']);

        // Contributions dashboard & correction responses
        Route::prefix('contributions')->group(function () {
            Route::get('/', [ContributionController::class, 'index']);
            Route::post('/', [ContributionController::class, 'store']);
            Route::get('/{place}', [ContributionController::class, 'show']);
            Route::put('/{place}', [ContributionController::class, 'update']);
            Route::post('/{place}/respond-correction', [ContributionController::class, 'respondToCorrection']);
        });
    });

    /*
    |----------------------------------------------------------------------
    | Administrator Endpoints (admin only — includes all verification & moderation)
    |----------------------------------------------------------------------
    */
    Route::middleware('role:admin')->group(function () {
        Route::prefix('users')->group(function () {
            Route::get('/', [UserController::class, 'index']);
            Route::get('/{user}', [UserController::class, 'show']);
            Route::patch('/{user}/status', [UserController::class, 'updateStatus']);
            Route::patch('/{user}/role', [UserController::class, 'updateRole']);
        });

        Route::post('/categories', [CategoryController::class, 'store']);
        Route::put('/categories/{category}', [CategoryController::class, 'update']);
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy']);

        Route::prefix('admin')->group(function () {
            Route::get('/dashboard', [AdminDashboardController::class, 'index']);

            // User management
            Route::get('/users', [UserController::class, 'index']);
            Route::patch('/users/{user}/status', [UserController::class, 'updateStatus']);
            Route::patch('/users/{user}/role', [UserController::class, 'updateRole']);

            // Places & Events directory
            Route::get('/places', [AdminController::class, 'places']);
            Route::delete('/places/{place}', [PlaceController::class, 'destroy']);
            Route::get('/events', [AdminController::class, 'events']);
            Route::delete('/events/{event}', [EventController::class, 'destroy']);

            // Verification & Moderation (transferred from removed Moderator role)
            Route::get('/submissions', [AdminVerificationController::class, 'submissions']);
            Route::get('/submissions/{place}', [AdminVerificationController::class, 'showSubmission']);
            Route::get('/submissions/{place}/history', [AdminVerificationController::class, 'history']);
            Route::post('/submissions/{place}/approve', [AdminVerificationController::class, 'approve']);
            Route::post('/submissions/{place}/reject', [AdminVerificationController::class, 'reject']);
            Route::post('/submissions/{place}/request-correction', [AdminVerificationController::class, 'requestCorrection']);
            Route::post('/submissions/{place}/reverify', [AdminVerificationController::class, 'reverify']);
            Route::post('/submissions/{place}/outdated', [AdminVerificationController::class, 'markOutdated']);
            Route::post('/verification/refresh-freshness', [AdminVerificationController::class, 'refreshFreshness']);
            Route::patch('/reviews/{review}', [AdminVerificationController::class, 'moderateReview']);
            Route::post('/events/{event}/approve', [AdminVerificationController::class, 'approveEvent']);
            Route::post('/events/{event}/reject', [AdminVerificationController::class, 'rejectEvent']);
            Route::post('/events/{event}/request-correction', [AdminVerificationController::class, 'requestEventCorrection']);

            // Accessibility Verification Management
            Route::patch('/places/{place}/accessibility', [AdminVerificationController::class, 'updatePlaceAccessibility']);
            Route::patch('/events/{event}/accessibility', [AdminVerificationController::class, 'updateEventAccessibility']);

            // Live Administrator Audit Logs (paginated)
            Route::get('/audit-logs', [AdminVerificationController::class, 'auditLogs']);

            // Content & Photo Reports
            Route::get('/reports', [AdminController::class, 'reports']);
            Route::patch('/reports/{report}', [AdminController::class, 'updateReport']);

            // Incorrect Location Reports
            Route::get('/location-reports', [AdminController::class, 'locationReports']);
            Route::patch('/location-reports/{report}', [AdminController::class, 'updateLocationReport']);

            // Community Photo Gallery administration
            Route::get('/gallery', [GalleryController::class, 'adminIndex']);
            Route::post('/gallery/{image}/approve', [GalleryController::class, 'approve']);
            Route::post('/gallery/{image}/reject', [GalleryController::class, 'reject']);
            Route::patch('/gallery/{image}', [GalleryController::class, 'updateAssociation']);
            Route::delete('/gallery/{image}', [GalleryController::class, 'destroy']);
        });
    });
});
