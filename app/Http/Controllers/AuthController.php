<?php

namespace App\Http\Controllers;

use App\Events\PendingUserRegistered;
use App\Jobs\SendWebPushNotification;
use App\Models\User;
use App\Models\Otp;
use App\Models\Invite;
use App\Models\DeviceTrust;
use App\Mail\OtpEmailNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\UniqueConstraintViolationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $user = User::where('email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid credentials.',
                'code' => 'INVALID_CREDENTIALS'
            ], 401);
        }

        // Enforce account state at credential-verification time so deactivation /
        // rejection is a real access revocation (not bypassable by re-login).
        if (in_array($user->status, [User::STATUS_DEACTIVATED, User::STATUS_REJECTED], true)) {
            return response()->json([
                'success' => false,
                'message' => 'This account is no longer active.',
                'code' => 'ACCOUNT_DISABLED'
            ], 403);
        }

        $rawToken = $request->cookie('device_trust_token');

        if ($rawToken) {
            $tokenHash = hash('sha256', $rawToken);
            $trust = DeviceTrust::where('user_id', $user->id)
                ->where('token_hash', $tokenHash)
                ->where('expires_at', '>', now())
                ->first();

            if ($trust) {
                // Trusted device found: revoke all other tokens
                $user->tokens()->delete();

                $token = $user->createToken('auth_token')->plainTextToken;

                // Update sanctum token id on the trust record
                $tokenId = explode('|', $token)[0];
                $trust->update(['sanctum_token_id' => $tokenId]);

                return response()->json([
                    'success' => true,
                    'data' => [
                        'user' => $user,
                        'token' => $token,
                    ]
                ]);
            }
        }

        // No valid trust: throttle OTP generation per user to prevent email
        // bombing / mail-cost abuse (60s cooldown between sends).
        $cooldownKey = 'otp_cooldown:' . $user->id;
        if (\Illuminate\Support\Facades\Cache::has($cooldownKey)) {
            return response()->json([
                'success' => false,
                'message' => 'Please wait before requesting another code.',
                'code' => 'OTP_COOLDOWN'
            ], 429);
        }
        \Illuminate\Support\Facades\Cache::put($cooldownKey, true, now()->addSeconds(60));

        $otpCode = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $sessionId = (string) Str::uuid();

        // Never log OTP codes outside local development.
        if (app()->isLocal()) {
            logger()->info("Generated OTP for {$user->email}: {$otpCode} (Session: {$sessionId})");
        }

        $otp = Otp::create([
            'otp_session_id' => $sessionId,
            'user_id' => $user->id,
            'code_hash' => bcrypt($otpCode),
            'expires_at' => now()->addMinutes(10),
        ]);

        try {
            Mail::to($user->email)->send(new OtpEmailNotification($otpCode));
        } catch (\Throwable $e) {
            report($e);
            // Roll back so the user can retry immediately rather than being stuck.
            $otp->delete();
            \Illuminate\Support\Facades\Cache::forget($cooldownKey);
            return response()->json([
                'success' => false,
                'message' => 'We could not send your login code. Please try again shortly.',
                'code' => 'MAIL_UNAVAILABLE'
            ], 503);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'requires_otp' => true,
                'otp_session_id' => $sessionId,
            ],
            'code' => 'OTP_REQUIRED'
        ], 202);
    }

    public function verifyOtp(Request $request)
    {
        $request->validate([
            'otp_session_id' => 'required|uuid',
            'code' => 'required|string|size:6',
        ]);

        $otp = Otp::where('otp_session_id', $request->otp_session_id)->first();

        if (!$otp || $otp->expires_at <= now() || !is_null($otp->used_at)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or expired OTP.',
                'code' => 'OTP_INVALID'
            ], 422);
        }

        if ($otp->attempt_count >= 3) {
            $otp->update(['used_at' => now()]);
            return response()->json([
                'success' => false,
                'message' => 'Max attempts reached.',
                'code' => 'OTP_MAX_ATTEMPTS'
            ], 429);
        }

        if (!Hash::check($request->code, $otp->code_hash)) {
            $otp->increment('attempt_count');
            if ($otp->attempt_count >= 3) {
                $otp->update(['used_at' => now()]);
                return response()->json([
                    'success' => false,
                    'message' => 'Max attempts reached.',
                    'code' => 'OTP_MAX_ATTEMPTS'
                ], 429);
            }
            return response()->json([
                'success' => false,
                'message' => 'Invalid OTP.',
                'code' => 'OTP_INVALID'
            ], 422);
        }

        // OTP Success — mark used atomically to prevent replay on concurrent requests
        $marked = Otp::where('id', $otp->id)->whereNull('used_at')->update(['used_at' => now()]);
        if (!$marked) {
            return response()->json([
                'success' => false,
                'message' => 'OTP already used.',
                'code' => 'OTP_INVALID',
            ], 422);
        }
        
        $user = $otp->user;
        $user->tokens()->delete();
        $token = $user->createToken('auth_token')->plainTextToken;
        $tokenId = explode('|', $token)[0];

        $rawDeviceToken = random_bytes(64);
        $deviceTokenHash = hash('sha256', bin2hex($rawDeviceToken));

        DeviceTrust::create([
            'user_id' => $user->id,
            'token_hash' => $deviceTokenHash,
            'sanctum_token_id' => $tokenId,
            'user_agent' => $request->userAgent(),
            'ip_address' => $request->ip(),
            'expires_at' => now()->addDays(7),
        ]);

        $cookie = Cookie::make(
            'device_trust_token',
            bin2hex($rawDeviceToken),
            60 * 24 * 7, // 7 days in minutes
            null,
            null,
            true, // secure
            true, // httpOnly
            false,
            'Strict' // sameSite
        );

        return response()->json([
            'success' => true,
            'data' => [
                'user' => $user,
                'token' => $token,
            ]
        ])->withCookie($cookie);
    }

    public function resendOtp(Request $request)
    {
        $request->validate([
            'otp_session_id' => 'required|uuid',
        ]);

        $oldOtp = Otp::where('otp_session_id', $request->otp_session_id)->first();

        if (!$oldOtp) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid session.',
                'code' => 'INVALID_SESSION'
            ], 422);
        }

        // A used or expired session can't mint new codes: otherwise one old
        // session id could be replayed to send unlimited emails.
        if ($oldOtp->used_at || $oldOtp->expires_at->isPast()) {
            return response()->json([
                'success' => false,
                'message' => 'This sign-in has expired. Please sign in again.',
                'code' => 'INVALID_SESSION'
            ], 422);
        }

        // Same per-user cooldown as login, so resend can't be used to email-bomb.
        $cooldownKey = 'otp_cooldown:' . $oldOtp->user_id;
        if (\Illuminate\Support\Facades\Cache::has($cooldownKey)) {
            return response()->json([
                'success' => false,
                'message' => 'Please wait before requesting another code.',
                'code' => 'OTP_COOLDOWN'
            ], 429);
        }
        \Illuminate\Support\Facades\Cache::put($cooldownKey, true, now()->addSeconds(60));

        $otpCode = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $sessionId = (string) Str::uuid();

        if (app()->isLocal()) {
            logger()->info("Generated OTP for {$oldOtp->user->email}: {$otpCode} (Session: {$sessionId})");
        }

        $newOtp = Otp::create([
            'otp_session_id' => $sessionId,
            'user_id' => $oldOtp->user_id,
            'code_hash' => bcrypt($otpCode),
            'expires_at' => now()->addMinutes(10),
        ]);

        try {
            Mail::to($oldOtp->user->email)->send(new OtpEmailNotification($otpCode));
        } catch (\Throwable $e) {
            report($e);
            // Keep the old session usable and let the user retry straight away.
            $newOtp->delete();
            \Illuminate\Support\Facades\Cache::forget($cooldownKey);
            return response()->json([
                'success' => false,
                'message' => 'We could not send your login code. Please try again shortly.',
                'code' => 'MAIL_UNAVAILABLE'
            ], 503);
        }

        // Only retire the old code once the new one has actually been sent.
        $oldOtp->update(['used_at' => now()]);

        return response()->json([
            'success' => true,
            'data' => [
                'otp_session_id' => $sessionId,
            ]
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        $cookie = Cookie::forget('device_trust_token');

        return response()->json([
            'success' => true,
            'message' => 'Logged out.'
        ])->withCookie($cookie);
    }

    public function me(Request $request)
    {
        return response()->json([
            'success' => true,
            'data' => $request->user()
        ]);
    }

    public function register(Request $request)
    {
        $request->validate([
            'token'                 => 'required|string',
            'name'                  => 'required|string|min:2|max:100',
            'password'              => 'required|string|min:8|confirmed',
        ]);

        // Consume the invite and create the user atomically. Locking the invite
        // row serialises concurrent submissions of the same token; the users
        // unique index is the final backstop against duplicate emails.
        try {
            $outcome = DB::transaction(function () use ($request) {
                $invite = Invite::where('token', $request->token)
                    ->where('status', 'pending')
                    ->where('expires_at', '>', now())
                    ->lockForUpdate()
                    ->first();

                if (!$invite) {
                    return ['error' => 'INVITE_INVALID'];
                }

                if (User::where('email', $invite->email)->exists()) {
                    return ['error' => 'EMAIL_REGISTERED'];
                }

                $user = User::create([
                    'name'     => $request->name,
                    'email'    => $invite->email,
                    'password' => $request->password,
                    'role'     => 'chat_user',
                    'status'   => User::STATUS_PENDING,
                ]);

                $invite->update(['status' => 'used']);

                return ['user' => $user];
            });
        } catch (UniqueConstraintViolationException) {
            return response()->json([
                'success' => false,
                'message' => 'This email address is already registered.',
                'code'    => 'EMAIL_REGISTERED',
            ], 422);
        }

        if (($outcome['error'] ?? null) === 'INVITE_INVALID') {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or expired invite token.',
                'code'    => 'INVITE_INVALID',
            ], 422);
        }

        if (($outcome['error'] ?? null) === 'EMAIL_REGISTERED') {
            return response()->json([
                'success' => false,
                'message' => 'This email address is already registered.',
                'code'    => 'EMAIL_REGISTERED',
            ], 422);
        }

        $user = $outcome['user'];

        $this->dispatchRealtime(new PendingUserRegistered($user));

        // Notify all admins about the new pending user
        User::where('role', 'admin')->where('status', User::STATUS_ACTIVE)->each(function ($admin) use ($user) {
            SendWebPushNotification::dispatch(
                $admin->id,
                'New registration',
                "New user awaiting approval: {$user->name}",
                '/admin/approval'
            )->onQueue('notifications');
        });

        // Issue a pending token so the frontend can show the authenticated /pending view
        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Account created. Waiting for admin approval.',
            'data'    => ['user' => $user, 'token' => $token],
        ]);
    }
}
