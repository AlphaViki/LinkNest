<?php

namespace Tests\Feature;

use App\Models\Block;
use App\Models\Conversation;
use App\Models\Invite;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Regression tests for the production-readiness security fixes:
 *   C-2  account-status enforced at login
 *   C-1  auth endpoints rate-limited
 *   H-1  block / disconnect enforced on the message + reaction write path
 *   H-2  media metadata bound to storage (existence + no reuse)
 */
class SecurityRegressionTest extends TestCase
{
    protected $encryptCookies = false;

    private function conversation(User $a, User $b, ?string $disconnectedAt = null): Conversation
    {
        [$u1, $u2] = $a->id < $b->id ? [$a->id, $b->id] : [$b->id, $a->id];
        return Conversation::create([
            'user1_id'        => $u1,
            'user2_id'        => $u2,
            'origin'          => 'request',
            'disconnected_at' => $disconnectedAt,
        ]);
    }

    // ── C-2: account status at login ────────────────────────────────────────

    public function test_deactivated_user_cannot_log_in(): void
    {
        $user = User::factory()->deactivated()->create(['password' => Hash::make('password')]);

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(403)
            ->assertJson(['success' => false, 'code' => 'ACCOUNT_DISABLED']);
    }

    public function test_rejected_user_cannot_log_in(): void
    {
        $user = User::factory()->rejected()->create(['password' => Hash::make('password')]);

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(403)
            ->assertJson(['code' => 'ACCOUNT_DISABLED']);
    }

    public function test_active_user_still_reaches_otp(): void
    {
        Mail::fake();
        $user = User::factory()->active()->create(['password' => Hash::make('password')]);

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(202)
            ->assertJson(['code' => 'OTP_REQUIRED']);
    }

    // ── C-1: rate limiting ──────────────────────────────────────────────────

    public function test_login_is_rate_limited_after_10_attempts(): void
    {
        $user = User::factory()->active()->create(['password' => Hash::make('password')]);

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'wrong'])
                ->assertStatus(401);
        }

        // 11th within the window is throttled
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertStatus(429);
    }

    public function test_otp_generation_is_throttled_per_user(): void
    {
        Mail::fake();
        $user = User::factory()->active()->create(['password' => Hash::make('password')]);

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(202);

        // Immediate second correct login hits the 60s OTP cooldown, not a new email
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(429)
            ->assertJson(['code' => 'OTP_COOLDOWN']);

        Mail::assertSentCount(1);
    }

    // ── H-1: block / disconnect on the write path ───────────────────────────

    public function test_cannot_send_message_when_blocked_by_recipient(): void
    {
        Event::fake();
        $me    = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->conversation($me, $other);

        Block::create(['blocker_id' => $other->id, 'blocked_id' => $me->id]);

        $this->actingAs($me)->postJson("/api/conversations/{$conv->id}/messages", [
            'type' => 'text', 'body' => 'let me in',
        ])->assertStatus(422)->assertJson(['code' => 'BLOCKED']);

        $this->assertDatabaseMissing('messages', ['conversation_id' => $conv->id, 'body' => 'let me in']);
    }

    public function test_cannot_send_message_to_disconnected_conversation(): void
    {
        Event::fake();
        $me    = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->conversation($me, $other, now()->toDateTimeString());

        $this->actingAs($me)->postJson("/api/conversations/{$conv->id}/messages", [
            'type' => 'text', 'body' => 'still here?',
        ])->assertStatus(422)->assertJson(['code' => 'CONV_CLOSED']);
    }

    public function test_cannot_react_on_disconnected_conversation(): void
    {
        Event::fake();
        $me    = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->conversation($me, $other, now()->toDateTimeString());
        $msg   = Message::factory()->create(['conversation_id' => $conv->id, 'sender_id' => $other->id]);

        $this->actingAs($me)->postJson("/api/messages/{$msg->id}/reactions", ['emoji' => '👍'])
            ->assertStatus(422)->assertJson(['code' => 'CONV_CLOSED']);
    }

    // ── H-2: media metadata bound to storage ────────────────────────────────

    public function test_media_message_with_nonexistent_path_is_rejected(): void
    {
        Event::fake();
        Storage::fake(config('filesystems.default'));

        $me    = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->conversation($me, $other);

        $this->actingAs($me)->postJson("/api/conversations/{$conv->id}/messages", [
            'type'      => 'image',
            'file_path' => 'media/images/2026/08/does-not-exist.jpg',
            'file_name' => 'x.jpg',
            'file_size' => 999999,
            'file_mime' => 'image/jpeg',
        ])->assertStatus(422)->assertJson(['code' => 'MEDIA_NOT_FOUND']);
    }

    public function test_media_message_cannot_reuse_an_already_attached_path(): void
    {
        Event::fake();
        $disk = config('filesystems.default');
        Storage::fake($disk);

        $me    = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->conversation($me, $other);

        $path = 'media/images/2026/08/real.jpg';
        Storage::disk($disk)->put($path, 'binary-bytes');

        // First send succeeds and re-derives size from storage (not the client's 999999)
        $this->actingAs($me)->postJson("/api/conversations/{$conv->id}/messages", [
            'type' => 'image', 'file_path' => $path, 'file_name' => 'real.jpg',
            'file_size' => 999999, 'file_mime' => 'image/jpeg',
        ])->assertStatus(200);

        $this->assertDatabaseHas('messages', [
            'file_path' => $path,
            'file_size' => strlen('binary-bytes'),
        ]);

        // Second send referencing the same object is rejected
        $this->actingAs($me)->postJson("/api/conversations/{$conv->id}/messages", [
            'type' => 'image', 'file_path' => $path, 'file_name' => 'real.jpg',
            'file_size' => 12, 'file_mime' => 'image/jpeg',
        ])->assertStatus(422)->assertJson(['code' => 'MEDIA_REUSED']);
    }

    // ── B-2: invite consumed atomically (no double-registration) ────────────

    public function test_invite_token_cannot_be_used_twice(): void
    {
        $invite = Invite::factory()->create();

        $this->postJson('/api/auth/register', [
            'token' => $invite->token, 'name' => 'First',
            'password' => 'secret123', 'password_confirmation' => 'secret123',
        ])->assertStatus(200);

        // The invite is now 'used' — a second registration on the same token fails
        // cleanly (422), never a 500 or a duplicate account.
        $this->postJson('/api/auth/register', [
            'token' => $invite->token, 'name' => 'Second',
            'password' => 'secret123', 'password_confirmation' => 'secret123',
        ])->assertStatus(422)->assertJson(['code' => 'INVITE_INVALID']);

        $this->assertEquals(1, User::where('email', $invite->email)->count());
    }
}
