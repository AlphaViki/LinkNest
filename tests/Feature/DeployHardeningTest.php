<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Otp;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The must-have fixes made before the first dev-server deploy.
 */
class DeployHardeningTest extends TestCase
{
    // ── CORS origins from env ───────────────────────────────────────────────

    public function test_cors_origins_default_to_local_dev(): void
    {
        $origins = config('cors.allowed_origins');
        $this->assertContains('http://localhost:5173', $origins);
        $this->assertNotContains('*', $origins);
    }

    public function test_cors_origins_are_read_from_env(): void
    {
        $_ENV['CORS_ALLOWED_ORIGINS'] = $_SERVER['CORS_ALLOWED_ORIGINS'] = ' https://dev.example.com , https://b.example.com ,';
        try {
            $config = require config_path('cors.php');
        } finally {
            unset($_ENV['CORS_ALLOWED_ORIGINS'], $_SERVER['CORS_ALLOWED_ORIGINS']);
        }

        $this->assertSame(['https://dev.example.com', 'https://b.example.com'], $config['allowed_origins']);
    }

    // ── Upload extension / MIME from content ────────────────────────────────

    public function test_upload_extension_comes_from_content_not_client_name(): void
    {
        Storage::fake('local', ['serve' => true]);
        $user = User::factory()->active()->create();

        $res = $this->actingAs($user)->postJson('/api/media/upload', [
            'file' => UploadedFile::fake()->image('photo.html'),
            'type' => 'image',
        ])->assertOk();

        $path = $res->json('data.file_path');
        $this->assertStringEndsWith('.jpg', $path);
        $this->assertStringNotContainsString('.html', $path);
        $this->assertSame('photo.html', $res->json('data.file_name')); // display name kept
        Storage::disk('local')->assertExists($path);
    }

    public function test_message_file_mime_comes_from_stored_file_not_request(): void
    {
        Storage::fake('local', ['serve' => true]);
        $a = User::factory()->active()->create();
        $b = User::factory()->active()->create();
        [$u1, $u2] = $a->id < $b->id ? [$a->id, $b->id] : [$b->id, $a->id];
        $conv = Conversation::create(['user1_id' => $u1, 'user2_id' => $u2, 'origin' => 'request']);

        $path = $this->actingAs($a)->postJson('/api/media/upload', [
            'file' => UploadedFile::fake()->image('p.jpg'),
            'type' => 'image',
        ])->json('data.file_path');

        $this->actingAs($a)->postJson("/api/conversations/{$conv->id}/messages", [
            'type'      => 'image',
            'file_path' => $path,
            'file_name' => 'p.jpg',
            'file_mime' => 'text/html',
        ])->assertOk()->assertJsonPath('data.file_mime', 'image/jpeg');
    }

    // ── Token expiry ────────────────────────────────────────────────────────

    public function test_login_token_expires(): void
    {
        $this->assertSame(20160, config('sanctum.expiration'));

        $user  = User::factory()->active()->create();
        $token = $user->createToken('auth_token')->plainTextToken;

        $this->withToken($token)->getJson('/api/auth/me')->assertOk();

        $this->travel(15)->days();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/auth/me')->assertStatus(401);
    }

    // ── OTP resend ──────────────────────────────────────────────────────────

    private function otpSession(User $user, array $attrs = []): string
    {
        $id = (string) Str::uuid();
        Otp::create(array_merge([
            'otp_session_id' => $id,
            'user_id'        => $user->id,
            'code_hash'      => Hash::make('123456'),
            'expires_at'     => now()->addMinutes(10),
        ], $attrs));
        return $id;
    }

    public function test_resend_refuses_used_session(): void
    {
        Mail::fake();
        $user = User::factory()->active()->create();
        $id   = $this->otpSession($user, ['used_at' => now()]);

        $this->postJson('/api/auth/otp/resend', ['otp_session_id' => $id])
            ->assertStatus(422)->assertJson(['code' => 'INVALID_SESSION']);
        Mail::assertNothingSent();
    }

    public function test_resend_refuses_expired_session(): void
    {
        Mail::fake();
        $user = User::factory()->active()->create();
        $id   = $this->otpSession($user, ['expires_at' => now()->subMinute()]);

        $this->postJson('/api/auth/otp/resend', ['otp_session_id' => $id])
            ->assertStatus(422)->assertJson(['code' => 'INVALID_SESSION']);
        Mail::assertNothingSent();
    }

    public function test_resend_has_a_cooldown(): void
    {
        Mail::fake();
        $user = User::factory()->active()->create();
        $id   = $this->otpSession($user);

        $newId = $this->postJson('/api/auth/otp/resend', ['otp_session_id' => $id])
            ->assertOk()->json('data.otp_session_id');

        $this->postJson('/api/auth/otp/resend', ['otp_session_id' => $newId])
            ->assertStatus(429)->assertJson(['code' => 'OTP_COOLDOWN']);

        $this->travel(61)->seconds();
        $this->postJson('/api/auth/otp/resend', ['otp_session_id' => $newId])->assertOk();
    }

    public function test_resend_mail_failure_returns_503_and_keeps_old_code(): void
    {
        $user = User::factory()->active()->create();
        $id   = $this->otpSession($user);

        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));

        $this->postJson('/api/auth/otp/resend', ['otp_session_id' => $id])
            ->assertStatus(503)->assertJson(['code' => 'MAIL_UNAVAILABLE']);

        $this->assertNull(Otp::where('otp_session_id', $id)->first()->used_at);
        $this->assertSame(1, Otp::where('user_id', $user->id)->count());
    }

    // ── Invite rate limits ──────────────────────────────────────────────────

    public function test_invite_creation_is_rate_limited_per_user(): void
    {
        Mail::fake();
        $user = User::factory()->active()->create();

        for ($i = 1; $i <= 10; $i++) {
            $this->actingAs($user)->postJson('/api/invites', ['email' => "friend{$i}@example.com"])
                ->assertSuccessful();
        }
        $this->actingAs($user)->postJson('/api/invites', ['email' => 'friend11@example.com'])
            ->assertStatus(429);

        // Another user has their own allowance.
        $other = User::factory()->active()->create();
        $this->actingAs($other)->postJson('/api/invites', ['email' => 'someone@example.com'])
            ->assertSuccessful();
    }

    public function test_invite_validate_is_rate_limited_without_touching_login_limit(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->getJson('/api/invites/validate/' . Str::random(64))->assertStatus(404);
        }
        $this->getJson('/api/invites/validate/' . Str::random(64))->assertStatus(429);

        // Login has its own counter.
        $this->postJson('/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'x'])
            ->assertStatus(401);
    }

    public function test_auth_routes_have_separate_rate_limit_counters(): void
    {
        Mail::fake();
        // Burn the whole login allowance from this IP…
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'x']);
        }
        $this->postJson('/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'x'])
            ->assertStatus(429);

        // …resend still works for a real session (it used to share the counter).
        $user = User::factory()->active()->create();
        $this->postJson('/api/auth/otp/resend', ['otp_session_id' => $this->otpSession($user)])
            ->assertOk();
    }

    // ── Horizon ─────────────────────────────────────────────────────────────

    public function test_only_admins_can_view_horizon(): void
    {
        $admin = User::factory()->admin()->create();
        $user  = User::factory()->active()->create();

        $this->assertTrue(Gate::forUser($admin)->allows('viewHorizon'));
        $this->assertFalse(Gate::forUser($user)->allows('viewHorizon'));
        $this->assertFalse(Gate::allows('viewHorizon'));
    }
}
