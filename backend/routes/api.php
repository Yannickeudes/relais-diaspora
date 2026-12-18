<?php

use App\Http\Controllers\Api\V1\AdminController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DemandController;
use App\Http\Controllers\Api\V1\MissionController;
use App\Http\Controllers\Api\V1\OfferController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PushSubscriptionController;
use App\Http\Controllers\Api\V1\WebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    // --- Public ---
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::post('/auth/otp/request', [AuthController::class, 'otpRequest'])->middleware('throttle:5,1');
    Route::post('/auth/otp/verify', [AuthController::class, 'otpVerify'])->middleware('throttle:10,1');

    // Webhook PSP : signature HMAC obligatoire, pas d'auth Sanctum.
    Route::post('/webhooks/psp', [WebhookController::class, 'psp'])->middleware('throttle:60,1');

    // Clé publique VAPID (F15) — publique par conception, nécessaire avant abonnement.
    Route::get('/push/vapid', [PushSubscriptionController::class, 'vapidKey'])->middleware('throttle:60,1');

    // Catalogue public des demandes ouvertes.
    Route::get('/demands', [DemandController::class, 'index']);
    Route::get('/demands/{demand}', [DemandController::class, 'show'])->whereNumber('demand');

    Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {

        // --- Compte ---
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        // --- Web Push (F15) ---
        Route::post('/push/subscriptions', [PushSubscriptionController::class, 'store'])->middleware('throttle:30,1');
        Route::delete('/push/subscriptions', [PushSubscriptionController::class, 'destroy'])->middleware('throttle:30,1');
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::get('/demands/mine', [DemandController::class, 'mine']);
        Route::get('/missions/mine', [DemandController::class, 'myMissions']);

        // --- Demandes ---
        Route::post('/demands', [DemandController::class, 'store'])->middleware('throttle:20,1');
        Route::patch('/demands/{demand}', [DemandController::class, 'update']);
        Route::delete('/demands/{demand}', [DemandController::class, 'destroy']);

        // --- Offres ---
        Route::post('/demands/{demand}/offers', [OfferController::class, 'store'])->middleware('throttle:30,1');
        Route::post('/demands/{demand}/offers/{offer}/accept', [OfferController::class, 'accept']);
        Route::post('/demands/{demand}/offers/{offer}/reject', [OfferController::class, 'reject']);
        Route::post('/demands/{demand}/offers/{offer}/withdraw', [OfferController::class, 'withdraw']);

        // --- Missions : suivi, preuves, chat, appel ---
        Route::get('/missions/{mission}', [MissionController::class, 'show']);
        Route::get('/missions/{mission}/steps', [MissionController::class, 'steps']);
        Route::post('/missions/{mission}/steps', [MissionController::class, 'storeStep'])->middleware('throttle:60,1');
        Route::get('/missions/{mission}/messages', [MissionController::class, 'messages']);
        Route::post('/missions/{mission}/messages', [MissionController::class, 'storeMessage'])->middleware('throttle:30,1');
        Route::get('/missions/{mission}/call-token', [MissionController::class, 'callToken'])->middleware('throttle:20,1');
        Route::post('/missions/{mission}/delivery-code', [MissionController::class, 'generateDeliveryCode']);
        Route::get('/missions/{mission}/steps/{step}/file', [MissionController::class, 'stepFile'])->name('api.v1.missions.steps.file');
        Route::post('/missions/{mission}/review', [MissionController::class, 'storeReview']);

        // --- Paiement ---
        Route::get('/missions/{mission}/payment', [PaymentController::class, 'show']);
        Route::post('/missions/{mission}/payments', [PaymentController::class, 'store'])->middleware('throttle:10,1');
        Route::post('/missions/{mission}/payments/confirm', [PaymentController::class, 'confirmDelivery'])->middleware('throttle:10,1');
        Route::post('/missions/{mission}/payments/receipt', [PaymentController::class, 'confirmReceipt'])->middleware('throttle:10,1');
        Route::post('/missions/{mission}/payments/dispute', [PaymentController::class, 'dispute'])->middleware('throttle:10,1');
        Route::post('/missions/{mission}/steps/{step}/release', [PaymentController::class, 'releaseMilestone'])->middleware('throttle:10,1');

        // --- Back-office : responsables et admins ---
        Route::middleware('role:responsable,admin')->prefix('admin')->group(function () {
            Route::get('/providers/pending', [AdminController::class, 'pendingProviders']);
            Route::post('/providers/{user}/validate', [AdminController::class, 'validateProvider']);
            Route::post('/providers/{user}/reject', [AdminController::class, 'rejectProvider']);
            Route::get('/alerts', [AdminController::class, 'alerts']);
            Route::post('/alerts/{alert}/resolve', [AdminController::class, 'resolveAlert']);
            Route::get('/disputes', [AdminController::class, 'disputes']);
            Route::post('/disputes/{dispute}/resolve', [AdminController::class, 'resolveDispute']);
        });
    });
});
