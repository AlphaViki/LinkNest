<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\InviteController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\ChatRequestController;
use App\Http\Controllers\ReactionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\MediaController;

// ── Auth ──────────────────────────────────────────────────────────────────────
Route::prefix('auth')->group(function () {
    // Named limiters (AppServiceProvider): each route has its own counter.
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth-login');
    Route::post('/otp/verify', [AuthController::class, 'verifyOtp'])->middleware('throttle:auth-otp-verify');
    Route::post('/otp/resend', [AuthController::class, 'resendOtp'])->middleware('throttle:auth-otp-resend');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:auth-register');

    Route::middleware(['auth:sanctum', 'update_last_seen'])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
    });
});

// ── Invites ───────────────────────────────────────────────────────────────────
Route::prefix('invites')->group(function () {
    // Public: throttled so tokens can't be brute-forced.
    Route::get('/validate/{token}', [InviteController::class, 'validateToken'])
        ->middleware('throttle:invite-validate');

    Route::middleware(['auth:sanctum', 'active', 'update_last_seen'])->group(function () {
        Route::get('/', [InviteController::class, 'index']);
        // Each invite sends an email: cap it per user (10 per hour).
        Route::post('/', [InviteController::class, 'store'])->middleware('throttle:invite-create');
        Route::delete('/{id}', [InviteController::class, 'destroy']);
    });
});

// ── Conversations & Messages ──────────────────────────────────────────────────
Route::prefix('conversations')->group(function () {
    $active = ['auth:sanctum', 'active', 'update_last_seen'];
    $admin  = ['auth:sanctum', 'active', 'role:admin', 'update_last_seen'];

    Route::middleware($active)->group(function () {
        Route::get('/', [ConversationController::class, 'index']);
        Route::get('/{id}', [ConversationController::class, 'show']);
        Route::get('/{id}/messages', [MessageController::class, 'index']);
        Route::post('/{id}/messages', [MessageController::class, 'store']);
        Route::post('/{id}/messages/read', [MessageController::class, 'markRead']);
        Route::post('/{id}/typing', [ConversationController::class, 'typing']);
        Route::post('/{id}/disconnect', [ConversationController::class, 'disconnect']);
        Route::post('/{id}/block', [ConversationController::class, 'block']);
        Route::post('/{id}/unblock', [ConversationController::class, 'unblock']);
        Route::get('/{id}/block-status', [ConversationController::class, 'isBlocked']);
    });

    Route::middleware($admin)->post('/', [ConversationController::class, 'store']);
});

Route::middleware(['auth:sanctum', 'active', 'update_last_seen'])->group(function () {
    Route::post('/messages/{id}/delivered', [MessageController::class, 'markDelivered']);
    Route::delete('/messages/{id}', [MessageController::class, 'destroy']);

    Route::post('/messages/{messageId}/reactions', [ReactionController::class, 'store']);
    Route::delete('/messages/{messageId}/reactions/{emoji}', [ReactionController::class, 'destroy']);

    Route::get('/users/available', [ChatRequestController::class, 'availableUsers']);

    Route::prefix('chat-requests')->group(function () {
        Route::get('/', [ChatRequestController::class, 'incoming']);
        Route::get('/sent', [ChatRequestController::class, 'outgoing']);
        Route::post('/', [ChatRequestController::class, 'store']);
        Route::post('/{id}/accept', [ChatRequestController::class, 'accept']);
        Route::post('/{id}/reject', [ChatRequestController::class, 'reject']);
    });

    Route::prefix('media')->group(function () {
        Route::post('/upload', [MediaController::class, 'upload']);
        Route::get('/download/{messageId}', [MediaController::class, 'download']);
    });

    Route::prefix('push')->group(function () {
        Route::post('/subscribe', [PushSubscriptionController::class, 'subscribe']);
        Route::delete('/unsubscribe', [PushSubscriptionController::class, 'unsubscribe']);
    });

    Route::prefix('profile')->group(function () {
        Route::get('/', [ProfileController::class, 'show']);
        Route::patch('/', [ProfileController::class, 'update']);
        Route::post('/avatar', [ProfileController::class, 'uploadAvatar']);
        Route::delete('/avatar', [ProfileController::class, 'deleteAvatar']);
        Route::post('/password', [ProfileController::class, 'changePassword']);
        Route::get('/blocked', [ProfileController::class, 'blockedUsers']);
        Route::delete('/blocked/{userId}', [ProfileController::class, 'unblockUser']);
    });
});

// ── Admin ─────────────────────────────────────────────────────────────────────
Route::middleware(['auth:sanctum', 'active', 'role:admin', 'update_last_seen'])
    ->prefix('admin')
    ->group(function () {
        Route::get('/pending', [AdminController::class, 'pending']);
        Route::post('/users/{id}/approve', [AdminController::class, 'approve']);
        Route::post('/users/{id}/reject', [AdminController::class, 'reject']);
        Route::get('/users', [AdminController::class, 'users']);
        Route::post('/users/{id}/deactivate', [AdminController::class, 'deactivate']);
        Route::post('/users/{id}/activate', [AdminController::class, 'activate']);
        Route::get('/invites', [AdminController::class, 'invites']);
    });

// ── Broadcasting auth (Sanctum-protected, under /api so CORS covers it) ──────
Route::middleware(['auth:sanctum', 'active'])
    ->post('/broadcasting/auth', [\Illuminate\Broadcasting\BroadcastController::class, 'authenticate']);
