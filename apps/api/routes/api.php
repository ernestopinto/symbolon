<?php

use App\Http\Controllers\Api\V1\AdminModerationController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DiscoveryController;
use App\Http\Controllers\Api\V1\EvidenceStreamController;
use App\Http\Controllers\Api\V1\JourneyController;
use App\Http\Controllers\Api\V1\MeProfileController;
use App\Http\Controllers\Api\V1\PhotoStreamController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\SeekerDiscoveryController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/regions', [ProfileController::class, 'regions']);
    Route::get('/object-categories', [DiscoveryController::class, 'categories']);

    Route::prefix('auth')->middleware('throttle:auth')->group(function (): void {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);
    });

    Route::get('/photos/{photoUuid}', [PhotoStreamController::class, 'show'])
        ->middleware('signed')
        ->name('api.v1.photos.show');

    Route::get('/evidences/{evidenceUuid}', [EvidenceStreamController::class, 'show'])
        ->middleware('signed')
        ->name('api.v1.evidences.show');

    Route::middleware(['auth:sanctum', 'account.active'])->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        Route::get('/me', [MeProfileController::class, 'show']);
        Route::put('/me/profile', [MeProfileController::class, 'update']);

        Route::post('/me/photos', [MeProfileController::class, 'storePhoto'])
            ->middleware('throttle:uploads');
        Route::delete('/me/photos/{photoUuid}', [MeProfileController::class, 'destroyPhoto']);

        Route::get('/profiles/{userUuid}', [ProfileController::class, 'show']);

        // Discovery Issue & Free-Pin Placement flow (SYM-002)
        Route::get('/discoveries', [DiscoveryController::class, 'index']);
        Route::get('/me/discoveries', [DiscoveryController::class, 'myDiscoveries']);
        Route::post('/discoveries', [DiscoveryController::class, 'store'])
            ->middleware('throttle:discoveries');
        Route::post('/discoveries/{discoveryUuid}/capture-session', [DiscoveryController::class, 'createCaptureSession'])
            ->middleware('throttle:discoveries');
        Route::post('/discoveries/{discoveryUuid}/placement', [DiscoveryController::class, 'submitPlacement'])
            ->middleware('throttle:uploads');
        Route::post('/discoveries/{discoveryUuid}/cancel', [DiscoveryController::class, 'cancel']);
        Route::get('/discoveries/{discoveryUuid}/transitions', [DiscoveryController::class, 'transitions']);

        // Seeker Enrollment, Seek Map & PoD Claim Arbitration (SYM-003)
        Route::get('/seek', [SeekerDiscoveryController::class, 'index']);
        Route::post('/discoveries/{discoveryUuid}/enroll', [SeekerDiscoveryController::class, 'enroll'])
            ->middleware('throttle:discoveries');
        Route::post('/discoveries/{discoveryUuid}/withdraw', [SeekerDiscoveryController::class, 'withdraw']);
        Route::post('/discoveries/{discoveryUuid}/seeker-capture-session', [SeekerDiscoveryController::class, 'createCaptureSession'])
            ->middleware('throttle:discoveries');
        Route::post('/discoveries/{discoveryUuid}/claims', [SeekerDiscoveryController::class, 'submitClaim'])
            ->middleware('throttle:uploads');

        // Interpretation, Issuer Decision, Private Reciprocal Journeys, Chat & Find Me (SYM-005)
        Route::post('/discoveries/{discoveryUuid}/interpretation', [JourneyController::class, 'submitInterpretation'])
            ->middleware('throttle:discoveries');
        Route::post('/discoveries/{discoveryUuid}/decision', [JourneyController::class, 'decideDiscovery'])
            ->middleware('throttle:discoveries');

        Route::get('/journeys', [JourneyController::class, 'index']);
        Route::get('/journeys/unread-summary', [JourneyController::class, 'unreadSummary']);
        Route::get('/journeys/{journeyUuid}', [JourneyController::class, 'show']);
        Route::post('/journeys/{journeyUuid}/reciprocal-discoveries', [JourneyController::class, 'createReciprocalDiscovery'])
            ->middleware('throttle:discoveries');
        Route::post('/journeys/{journeyUuid}/chat/consent', [JourneyController::class, 'consentChat']);
        Route::get('/journeys/{journeyUuid}/messages', [JourneyController::class, 'messages']);
        Route::post('/journeys/{journeyUuid}/messages', [JourneyController::class, 'sendMessage'])
            ->middleware('throttle:chat');
        Route::post('/journeys/{journeyUuid}/next-cycle/propose', [JourneyController::class, 'proposeNextCycle']);
        Route::post('/journeys/{journeyUuid}/next-cycle/accept', [JourneyController::class, 'acceptNextCycle']);
        Route::post('/journeys/{journeyUuid}/meetings', [JourneyController::class, 'proposeMeeting'])
            ->middleware('throttle:discoveries');
        Route::post('/journeys/{journeyUuid}/meetings/{meetingUuid}/respond', [JourneyController::class, 'respondMeeting']);
        Route::post('/journeys/{journeyUuid}/pause', [JourneyController::class, 'pause']);
        Route::post('/journeys/{journeyUuid}/resume', [JourneyController::class, 'resume']);
        Route::post('/journeys/{journeyUuid}/close', [JourneyController::class, 'close']);

        // Admin / Moderator review endpoints (RBAC enforced server-side)
        Route::prefix('admin')
            ->middleware('platform.role:admin,moderator')
            ->group(function (): void {
                Route::get('/discoveries/pending', [AdminModerationController::class, 'pending']);
                Route::post('/discoveries/{discoveryUuid}/approve', [AdminModerationController::class, 'approve']);
                Route::post('/discoveries/{discoveryUuid}/reject', [AdminModerationController::class, 'reject']);

                Route::get('/claims/review', [AdminModerationController::class, 'pendingClaims']);
                Route::post('/claims/{claimUuid}/approve', [AdminModerationController::class, 'approveClaim']);
                Route::post('/claims/{claimUuid}/reject', [AdminModerationController::class, 'rejectClaim']);
            });
    });
});
