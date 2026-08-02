<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Media upload/download guards. The *success* responses call temporaryUrl(),
 * which only the S3 driver supports, so those are exercised in staging against
 * real S3; here we lock down the validation + authorization paths that return
 * before any signed-URL generation.
 */
class MediaTest extends TestCase
{
    private function conversation(User $a, User $b): Conversation
    {
        [$u1, $u2] = $a->id < $b->id ? [$a->id, $b->id] : [$b->id, $a->id];
        return Conversation::create(['user1_id' => $u1, 'user2_id' => $u2, 'origin' => 'request']);
    }

    // ── Upload ──────────────────────────────────────────────────────────────

    public function test_upload_requires_authentication(): void
    {
        $this->postJson('/api/media/upload', [])->assertStatus(401);
    }

    public function test_upload_requires_a_file_and_type(): void
    {
        $user = User::factory()->active()->create();
        $this->actingAs($user)->postJson('/api/media/upload', [])->assertStatus(422);
    }

    public function test_upload_rejects_type_outside_enum(): void
    {
        $user = User::factory()->active()->create();
        $this->actingAs($user)->postJson('/api/media/upload', [
            'file' => UploadedFile::fake()->image('photo.jpg'),
            'type' => 'executable',
        ])->assertStatus(422);
    }

    public function test_upload_rejects_mime_that_does_not_match_declared_type(): void
    {
        $user = User::factory()->active()->create();

        // A real JPEG declared as a video — magic-byte detection must reject it.
        $this->actingAs($user)->postJson('/api/media/upload', [
            'file' => UploadedFile::fake()->image('photo.jpg'),
            'type' => 'video',
        ])->assertStatus(422)->assertJson(['code' => 'MIME_MISMATCH']);
    }

    public function test_upload_rejects_oversize_file(): void
    {
        $user = User::factory()->active()->create();

        // 21 MB > 20 MB cap
        $this->actingAs($user)->postJson('/api/media/upload', [
            'file' => UploadedFile::fake()->create('big.bin', 21000),
            'type' => 'file',
        ])->assertStatus(422);
    }

    // ── Download ────────────────────────────────────────────────────────────

    public function test_download_returns_403_for_non_participant(): void
    {
        $outsider = User::factory()->active()->create();
        $a        = User::factory()->active()->create();
        $b        = User::factory()->active()->create();
        $conv     = $this->conversation($a, $b);

        $msg = Message::factory()->create([
            'conversation_id' => $conv->id,
            'sender_id'       => $a->id,
            'type'            => 'file',
            'file_path'       => 'media/files/2026/08/x.pdf',
        ]);

        $this->actingAs($outsider)->getJson("/api/media/download/{$msg->id}")
            ->assertStatus(403);
    }

    public function test_download_returns_410_when_media_expired(): void
    {
        $a    = User::factory()->active()->create();
        $b    = User::factory()->active()->create();
        $conv = $this->conversation($a, $b);

        // file_path nulled by the expiry sweep
        $msg = Message::factory()->create([
            'conversation_id' => $conv->id,
            'sender_id'       => $a->id,
            'type'            => 'file',
            'file_path'       => null,
        ]);

        $this->actingAs($a)->getJson("/api/media/download/{$msg->id}")
            ->assertStatus(410)->assertJson(['code' => 'MEDIA_EXPIRED']);
    }
}
