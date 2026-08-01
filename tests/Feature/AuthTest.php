<?php

namespace Tests\Feature;

use App\Models\DeviceTrust;
use App\Models\Invite;
use App\Models\Otp;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuthTest extends TestCase
{
    // API routes don't use EncryptCookies middleware, so send cookies as plain text
    protected $encryptCookies = false;
    // â”€â”€ Login â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_login_requires_email_and_password(): void
    {
        $this->postJson('/api/auth/login', [])
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function test_login_with_invalid_password_returns_401(): void
    {
        $user = User::factory()->active()->create(['password' => Hash::make('secret')]);

        $this->postJson('/api/auth/login', [
            'email'    => $user->email,
            'password' => 'wrongpassword',
        ])
            ->assertStatus(401)
            ->assertJson(['success' => false, 'code' => 'INVALID_CREDENTIALS']);
    }

    public function test_login_with_nonexistent_email_returns_401(): void
    {
        $this->postJson('/api/auth/login', [
            'email'    => 'nobody@example.com',
            'password' => 'secret',
        ])
            ->assertStatus(401)
            ->assertJson(['success' => false, 'code' => 'INVALID_CREDENTIALS']);
    }

    public function test_login_with_correct_credentials_returns_otp_required(): void
    {
        Mail::fake();

        $user = User::factory()->active()->create(['password' => Hash::make('password')]);

        $this->postJson('/api/auth/login', [
            'email'    => $user->email,
            'password' => 'password',
        ])
            ->assertStatus(202)
            ->assertJson([
                'success' => true,
                'code'    => 'OTP_REQUIRED',
                'data'    => ['requires_otp' => true],
            ])
            ->assertJsonStructure(['data' => ['otp_session_id']]);

        $this->assertDatabaseHas('otps', ['user_id' => $user->id]);
    }

    public function test_login_with_trusted_device_cookie_skips_otp(): void
    {
        $user    = User::factory()->active()->create(['password' => Hash::make('password')]);
        $token   = $user->createToken('auth_token')->plainTextToken;
        $tokenId = (int) explode('|', $token)[0];

        $rawToken  = random_bytes(64);
        $tokenHash = hash('sha256', bin2hex($rawToken));

        DeviceTrust::create([
            'user_id'          => $user->id,
            'token_hash'       => $tokenHash,
            'sanctum_token_id' => $tokenId,
            'expires_at'       => now()->addDays(7),
        ]);

        $response = $this->call(
            'POST',
            '/api/auth/login',
            [],
            ['device_trust_token' => bin2hex($rawToken)],
            [],
            ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'],
            json_encode(['email' => $user->email, 'password' => 'password'])
        );

        $response->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonStructure(['data' => ['user', 'token']]);
    }

    public function test_login_with_expired_device_trust_still_requires_otp(): void
    {
        Mail::fake();

        $user    = User::factory()->active()->create(['password' => Hash::make('password')]);
        $token   = $user->createToken('auth_token')->plainTextToken;
        $tokenId = (int) explode('|', $token)[0];

        $rawToken  = random_bytes(64);
        $tokenHash = hash('sha256', bin2hex($rawToken));

        DeviceTrust::create([
            'user_id'          => $user->id,
            'token_hash'       => $tokenHash,
            'sanctum_token_id' => $tokenId,
            'expires_at'       => now()->subDay(), // expired
        ]);

        $this->withCookie('device_trust_token', bin2hex($rawToken))
            ->postJson('/api/auth/login', [
                'email'    => $user->email,
                'password' => 'password',
            ])
            ->assertStatus(202)
            ->assertJson(['code' => 'OTP_REQUIRED']);
    }

    // â”€â”€ Verify OTP â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_verify_otp_with_valid_code_returns_token_and_sets_device_cookie(): void
    {
        $user      = User::factory()->active()->create();
        $code      = '123456';
        $sessionId = (string) Str::uuid();

        Otp::create([
            'otp_session_id' => $sessionId,
            'user_id'        => $user->id,
            'code_hash'      => Hash::make($code),
            'expires_at'     => now()->addMinutes(10),
        ]);

        $response = $this->postJson('/api/auth/otp/verify', [
            'otp_session_id' => $sessionId,
            'code'           => $code,
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonStructure(['data' => ['user', 'token']]);

        $this->assertNotNull(Otp::where('otp_session_id', $sessionId)->first()->used_at);
        $this->assertDatabaseHas('device_trusts', ['user_id' => $user->id]);
    }

    public function test_verify_otp_with_expired_otp_returns_422(): void
    {
        $user      = User::factory()->active()->create();
        $sessionId = (string) Str::uuid();

        Otp::create([
            'otp_session_id' => $sessionId,
            'user_id'        => $user->id,
            'code_hash'      => Hash::make('123456'),
            'expires_at'     => now()->subMinutes(5),
        ]);

        $this->postJson('/api/auth/otp/verify', [
            'otp_session_id' => $sessionId,
            'code'           => '123456',
        ])
            ->assertStatus(422)
            ->assertJson(['success' => false, 'code' => 'OTP_INVALID']);
    }

    public function test_verify_otp_with_already_used_otp_returns_422(): void
    {
        $user      = User::factory()->active()->create();
        $sessionId = (string) Str::uuid();

        Otp::create([
            'otp_session_id' => $sessionId,
            'user_id'        => $user->id,
            'code_hash'      => Hash::make('123456'),
            'expires_at'     => now()->addMinutes(10),
            'used_at'        => now()->subMinute(),
        ]);

        $this->postJson('/api/auth/otp/verify', [
            'otp_session_id' => $sessionId,
            'code'           => '123456',
        ])
            ->assertStatus(422)
            ->assertJson(['success' => false, 'code' => 'OTP_INVALID']);
    }

    public function test_verify_otp_with_wrong_code_increments_attempt_count(): void
    {
        $user      = User::factory()->active()->create();
        $sessionId = (string) Str::uuid();

        Otp::create([
            'otp_session_id' => $sessionId,
            'user_id'        => $user->id,
            'code_hash'      => Hash::make('123456'),
            'expires_at'     => now()->addMinutes(10),
        ]);

        $this->postJson('/api/auth/otp/verify', [
            'otp_session_id' => $sessionId,
            'code'           => '000000',
        ])->assertStatus(422);

        $this->assertDatabaseHas('otps', [
            'otp_session_id' => $sessionId,
            'attempt_count'  => 1,
        ]);
    }

    public function test_verify_otp_locks_after_3_failed_attempts(): void
    {
        $user      = User::factory()->active()->create();
        $sessionId = (string) Str::uuid();

        Otp::create([
            'otp_session_id' => $sessionId,
            'user_id'        => $user->id,
            'code_hash'      => Hash::make('123456'),
            'expires_at'     => now()->addMinutes(10),
        ]);

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/auth/otp/verify', [
                'otp_session_id' => $sessionId,
                'code'           => '000000',
            ]);
        }

        $this->assertNotNull(Otp::where('otp_session_id', $sessionId)->first()->used_at);
    }

    public function test_verify_otp_returns_429_when_attempt_count_already_maxed(): void
    {
        $user      = User::factory()->active()->create();
        $sessionId = (string) Str::uuid();

        Otp::create([
            'otp_session_id' => $sessionId,
            'user_id'        => $user->id,
            'code_hash'      => Hash::make('123456'),
            'attempt_count'  => 3,
            'expires_at'     => now()->addMinutes(10),
        ]);

        $this->postJson('/api/auth/otp/verify', [
            'otp_session_id' => $sessionId,
            'code'           => '123456',
        ])
            ->assertStatus(429)
            ->assertJson(['success' => false, 'code' => 'OTP_MAX_ATTEMPTS']);
    }

    public function test_verify_otp_requires_valid_uuid_session_id(): void
    {
        $this->postJson('/api/auth/otp/verify', [
            'otp_session_id' => 'not-a-uuid',
            'code'           => '123456',
        ])->assertStatus(422);
    }

    // â”€â”€ Resend OTP â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_resend_otp_creates_new_session_and_invalidates_old(): void
    {
        Mail::fake();

        $user      = User::factory()->active()->create();
        $sessionId = (string) Str::uuid();

        Otp::create([
            'otp_session_id' => $sessionId,
            'user_id'        => $user->id,
            'code_hash'      => Hash::make('123456'),
            'expires_at'     => now()->addMinutes(10),
        ]);

        $response = $this->postJson('/api/auth/otp/resend', [
            'otp_session_id' => $sessionId,
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonStructure(['data' => ['otp_session_id']]);

        $this->assertNotNull(Otp::where('otp_session_id', $sessionId)->first()->used_at);

        $newSessionId = $response->json('data.otp_session_id');
        $this->assertNotEquals($sessionId, $newSessionId);
        $this->assertDatabaseHas('otps', ['otp_session_id' => $newSessionId]);
    }

    public function test_resend_otp_with_invalid_session_returns_422(): void
    {
        $this->postJson('/api/auth/otp/resend', [
            'otp_session_id' => (string) Str::uuid(),
        ])
            ->assertStatus(422)
            ->assertJson(['success' => false, 'code' => 'INVALID_SESSION']);
    }

    // â”€â”€ Logout â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_logout_revokes_current_token(): void
    {
        $user  = User::factory()->active()->create();
        $token = $user->createToken('auth_token')->plainTextToken;

        $this->withHeader('Authorization', "Bearer $token")
            ->postJson('/api/auth/logout')
            ->assertStatus(200)
            ->assertJson(['success' => true, 'message' => 'Logged out.']);

        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);
    }

    public function test_logout_requires_authentication(): void
    {
        $this->postJson('/api/auth/logout')->assertStatus(401);
    }

    // â”€â”€ Me â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_me_returns_current_authenticated_user(): void
    {
        $user = User::factory()->active()->create();

        $this->actingAs($user)->getJson('/api/auth/me')
            ->assertStatus(200)
            ->assertJson(['success' => true, 'data' => ['id' => $user->id, 'email' => $user->email]]);
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/auth/me')->assertStatus(401);
    }

    public function test_pending_user_can_access_me(): void
    {
        $user = User::factory()->pending()->create();

        // /api/auth/me only has auth:sanctum, not 'active' middleware
        $this->actingAs($user)->getJson('/api/auth/me')
            ->assertStatus(200)
            ->assertJson(['data' => ['id' => $user->id]]);
    }

    // â”€â”€ Register â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_register_with_valid_invite_creates_pending_user(): void
    {
        $inviter = User::factory()->active()->create();
        $invite  = Invite::factory()->create(['inviter_id' => $inviter->id]);

        $response = $this->postJson('/api/auth/register', [
            'token'                 => $invite->token,
            'name'                  => 'New User',
            'password'              => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonStructure(['data' => ['user', 'token']]);

        $this->assertDatabaseHas('users', [
            'email'  => $invite->email,
            'status' => User::STATUS_PENDING,
            'role'   => 'chat_user',
        ]);

        $this->assertDatabaseHas('invites', [
            'id'     => $invite->id,
            'status' => 'used',
        ]);
    }

    public function test_register_with_invalid_token_returns_422(): void
    {
        $this->postJson('/api/auth/register', [
            'token'                 => 'definitely-not-a-real-token',
            'name'                  => 'New User',
            'password'              => 'secret123',
            'password_confirmation' => 'secret123',
        ])
            ->assertStatus(422)
            ->assertJson(['success' => false, 'code' => 'INVITE_INVALID']);
    }

    public function test_register_with_expired_invite_returns_422(): void
    {
        $invite = Invite::factory()->expired()->create();

        $this->postJson('/api/auth/register', [
            'token'                 => $invite->token,
            'name'                  => 'New User',
            'password'              => 'secret123',
            'password_confirmation' => 'secret123',
        ])
            ->assertStatus(422)
            ->assertJson(['success' => false, 'code' => 'INVITE_INVALID']);
    }

    public function test_register_with_already_registered_email_returns_422(): void
    {
        $invite = Invite::factory()->create();
        User::factory()->create(['email' => $invite->email]);

        $this->postJson('/api/auth/register', [
            'token'                 => $invite->token,
            'name'                  => 'New User',
            'password'              => 'secret123',
            'password_confirmation' => 'secret123',
        ])
            ->assertStatus(422)
            ->assertJson(['success' => false, 'code' => 'EMAIL_REGISTERED']);
    }

    public function test_register_requires_password_confirmation(): void
    {
        $invite = Invite::factory()->create();

        $this->postJson('/api/auth/register', [
            'token'                 => $invite->token,
            'name'                  => 'New User',
            'password'              => 'secret123',
            'password_confirmation' => 'different456',
        ])->assertStatus(422);
    }
}
