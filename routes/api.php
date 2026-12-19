<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AdminDashboardController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ContributionController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\ModeratorController;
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
| Public Health Check (kept compatible with locora-frontend)
|--------------------------------------------------------------------------
*/
Route::get('/health', function () {
    return response()->json([
        'success' => true,
        'message' => 'LOCORA API is working!',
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
});

/*
|--------------------------------------------------------------------------
| Authenticated User Endpoints (All Active Roles)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {
    // Legacy alias returning consistent JSON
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

    // Reports & Notifications
    Route::post('/reports', [ReportController::class, 'store']);
    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index']);
        Route::patch('/read-all', [NotificationController::class, 'markAllRead']);
        Route::patch('/{notification}/read', [NotificationController::class, 'markRead']);
    });

    /*
    |----------------------------------------------------------------------
    | Contributor Endpoints (contributor, moderator, admin)
    |----------------------------------------------------------------------
    */
    Route::middleware('role:contributor,moderator,admin')->group(function () {
        // Places & Business submissions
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

        // Contributions dashboard
        Route::prefix('contributions')->group(function () {
            Route::get('/', [ContributionController::class, 'index']);
            Route::post('/', [ContributionController::class, 'store']);
            Route::get('/{place}', [ContributionController::class, 'show']);
            Route::put('/{place}', [ContributionController::class, 'update']);
        });
    });

    /*
    |----------------------------------------------------------------------
    | Moderator Endpoints (moderator, admin)
    |----------------------------------------------------------------------
    */
    Route::middleware('role:moderator,admin')->prefix('moderator')->group(function () {
        Route::get('/submissions', [ModeratorController::class, 'submissions']);
        Route::get('/submissions/{place}', [ModeratorController::class, 'showSubmission']);
        Route::get('/submissions/{place}/history', [ModeratorController::class, 'history']);
        Route::post('/submissions/{place}/approve', [ModeratorController::class, 'approve']);
        Route::post('/submissions/{place}/reject', [ModeratorController::class, 'reject']);
        Route::post('/submissions/{place}/reverify', [ModeratorController::class, 'reverify']);
        Route::patch('/reviews/{review}', [ModeratorController::class, 'moderateReview']);
        Route::post('/events/{event}/approve', [ModeratorController::class, 'approveEvent']);
        Route::post('/events/{event}/reject', [ModeratorController::class, 'rejectEvent']);
    });

    /*
    |----------------------------------------------------------------------
    | Administrator Endpoints (admin only)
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
            Route::get('/users', [UserController::class, 'index']);
            Route::patch('/users/{user}/status', [UserController::class, 'updateStatus']);
            Route::patch('/users/{user}/role', [UserController::class, 'updateRole']);
            Route::get('/places', [AdminController::class, 'places']);
            Route::delete('/places/{place}', [PlaceController::class, 'destroy']);
            Route::get('/events', [AdminController::class, 'events']);
            Route::delete('/events/{event}', [EventController::class, 'destroy']);
            Route::get('/reports', [AdminController::class, 'reports']);
            Route::patch('/reports/{report}', [AdminController::class, 'updateReport']);
            Route::get('/moderators', [AdminController::class, 'moderators']);
        });
    });
});
