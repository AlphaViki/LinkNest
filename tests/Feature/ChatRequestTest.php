<?php

namespace Tests\Feature;

use App\Models\ChatRequest;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class ChatRequestTest extends TestCase
{
    private function makeConversation(User $a, User $b): Conversation
    {
        [$u1, $u2] = $a->id < $b->id ? [$a->id, $b->id] : [$b->id, $a->id];
        return Conversation::create([
            'user1_id' => $u1,
            'user2_id' => $u2,
            'origin'   => 'invite',
        ]);
    }

    // â”€â”€ Available Users â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_available_users_excludes_self(): void
    {
        $user = User::factory()->active()->create();
        User::factory()->active()->count(3)->create();

        $ids = collect($this->actingAs($user)->getJson('/api/users/available')->json('data'))
            ->pluck('id')->toArray();

        $this->assertNotContains($user->id, $ids);
    }

    public function test_available_users_excludes_already_connected_users(): void
    {
        $user      = User::factory()->active()->create();
        $connected = User::factory()->active()->create();
        $available = User::factory()->active()->create();

        $this->makeConversation($user, $connected);

        $ids = collect($this->actingAs($user)->getJson('/api/users/available')->json('data'))
            ->pluck('id')->toArray();

        $this->assertNotContains($connected->id, $ids);
        $this->assertContains($available->id, $ids);
    }

    public function test_available_users_excludes_pending_request_targets(): void
    {
        $user    = User::factory()->active()->create();
        $target  = User::factory()->active()->create();
        User::factory()->active()->create();

        ChatRequest::create([
            'sender_id'   => $user->id,
            'receiver_id' => $target->id,
            'status'      => 0,
            'expires_at'  => now()->addDays(30),
        ]);

        $ids = collect($this->actingAs($user)->getJson('/api/users/available')->json('data'))
            ->pluck('id')->toArray();

        $this->assertNotContains($target->id, $ids);
    }

    public function test_available_users_excludes_users_in_7_day_cooling_period(): void
    {
        $user   = User::factory()->active()->create();
        $target = User::factory()->active()->create();

        ChatRequest::create([
            'sender_id'    => $user->id,
            'receiver_id'  => $target->id,
            'status'       => 2,
            'expires_at'   => now()->addDays(30),
            'responded_at' => now()->subDays(3),
        ]);

        $ids = collect($this->actingAs($user)->getJson('/api/users/available')->json('data'))
            ->pluck('id')->toArray();

        $this->assertNotContains($target->id, $ids);
    }

    public function test_available_users_includes_users_past_cooling_period(): void
    {
        $user   = User::factory()->active()->create();
        $target = User::factory()->active()->create();

        ChatRequest::create([
            'sender_id'    => $user->id,
            'receiver_id'  => $target->id,
            'status'       => 2,
            'expires_at'   => now()->addDays(30),
            'responded_at' => now()->subDays(8), // outside the 7-day cooling window
        ]);

        $ids = collect($this->actingAs($user)->getJson('/api/users/available')->json('data'))
            ->pluck('id')->toArray();

        $this->assertContains($target->id, $ids);
    }

    public function test_available_users_excludes_inactive_users(): void
    {
        $user      = User::factory()->active()->create();
        $inactive  = User::factory()->deactivated()->create();
        $available = User::factory()->active()->create();

        $ids = collect($this->actingAs($user)->getJson('/api/users/available')->json('data'))
            ->pluck('id')->toArray();

        $this->assertNotContains($inactive->id, $ids);
        $this->assertContains($available->id, $ids);
    }

    public function test_available_users_includes_active_admins(): void
    {
        // Admins are full chat participants and must be discoverable.
        $user  = User::factory()->active()->create();
        $admin = User::factory()->admin()->create();

        $ids = collect($this->actingAs($user)->getJson('/api/users/available')->json('data'))
            ->pluck('id')->toArray();

        $this->assertContains($admin->id, $ids);
    }

    // â”€â”€ Incoming Requests â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_incoming_returns_pending_requests_addressed_to_user(): void
    {
        $user   = User::factory()->active()->create();
        $sender = User::factory()->active()->create();

        ChatRequest::create([
            'sender_id'   => $sender->id,
            'receiver_id' => $user->id,
            'status'      => 0,
            'expires_at'  => now()->addDays(30),
        ]);

        $response = $this->actingAs($user)->getJson('/api/chat-requests');

        $response->assertStatus(200)->assertJson(['success' => true]);
        $this->assertCount(1, $response->json('data'));
    }

    public function test_incoming_does_not_return_accepted_or_rejected_requests(): void
    {
        $user = User::factory()->active()->create();
        $s1   = User::factory()->active()->create();
        $s2   = User::factory()->active()->create();

        ChatRequest::create(['sender_id' => $s1->id, 'receiver_id' => $user->id, 'status' => 1, 'expires_at' => now()->addDays(30)]);
        ChatRequest::create(['sender_id' => $s2->id, 'receiver_id' => $user->id, 'status' => 2, 'expires_at' => now()->addDays(30)]);

        $response = $this->actingAs($user)->getJson('/api/chat-requests');

        $this->assertCount(0, $response->json('data'));
    }

    // â”€â”€ Outgoing Requests â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_outgoing_returns_requests_sent_by_user(): void
    {
        $user     = User::factory()->active()->create();
        $receiver = User::factory()->active()->create();

        ChatRequest::create([
            'sender_id'   => $user->id,
            'receiver_id' => $receiver->id,
            'status'      => 0,
            'expires_at'  => now()->addDays(30),
        ]);

        $response = $this->actingAs($user)->getJson('/api/chat-requests/sent');

        $response->assertStatus(200)->assertJson(['success' => true]);
        $this->assertCount(1, $response->json('data'));
    }

    // â”€â”€ Store â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_store_creates_pending_chat_request(): void
    {
        Event::fake();

        $user  = User::factory()->active()->create();
        $other = User::factory()->active()->create();

        $this->actingAs($user)->postJson('/api/chat-requests', ['receiver_id' => $other->id])
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('chat_requests', [
            'sender_id'   => $user->id,
            'receiver_id' => $other->id,
            'status'      => 0,
        ]);
    }

    public function test_store_cannot_send_request_to_self(): void
    {
        $user = User::factory()->active()->create();

        $this->actingAs($user)->postJson('/api/chat-requests', ['receiver_id' => $user->id])
            ->assertStatus(422)
            ->assertJson(['success' => false, 'code' => 'INVALID_REQUEST']);
    }

    public function test_store_auto_accepts_when_mutual_request_exists(): void
    {
        Event::fake();

        $userA = User::factory()->active()->create();
        $userB = User::factory()->active()->create();

        // B already sent a request to A
        ChatRequest::create([
            'sender_id'   => $userB->id,
            'receiver_id' => $userA->id,
            'status'      => 0,
            'expires_at'  => now()->addDays(30),
        ]);

        // A sends a request to B â€” should auto-accept
        $this->actingAs($userA)->postJson('/api/chat-requests', ['receiver_id' => $userB->id])
            ->assertStatus(200)
            ->assertJson(['success' => true, 'data' => ['auto_accepted' => true]])
            ->assertJsonStructure(['data' => ['conversation_id']]);

        $this->assertDatabaseHas('conversations', ['origin' => 'request']);
    }

    public function test_store_requires_receiver_id(): void
    {
        $user = User::factory()->active()->create();

        $this->actingAs($user)->postJson('/api/chat-requests', [])
            ->assertStatus(422);
    }

    public function test_store_rejects_duplicate_pending_request(): void
    {
        Event::fake();

        $user  = User::factory()->active()->create();
        $other = User::factory()->active()->create();

        $this->actingAs($user)->postJson('/api/chat-requests', ['receiver_id' => $other->id])
            ->assertStatus(200);

        // Re-sending while the first is still pending must not stack a second row.
        $this->actingAs($user)->postJson('/api/chat-requests', ['receiver_id' => $other->id])
            ->assertStatus(422)
            ->assertJson(['success' => false, 'code' => 'REQUEST_PENDING']);

        $this->assertEquals(1, ChatRequest::where('sender_id', $user->id)
            ->where('receiver_id', $other->id)->count());
    }

    public function test_store_rejects_request_to_already_connected_user(): void
    {
        $user  = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $this->makeConversation($user, $other);

        $this->actingAs($user)->postJson('/api/chat-requests', ['receiver_id' => $other->id])
            ->assertStatus(422)
            ->assertJson(['success' => false, 'code' => 'ALREADY_CONNECTED']);

        $this->assertDatabaseMissing('chat_requests', [
            'sender_id'   => $user->id,
            'receiver_id' => $other->id,
        ]);
    }

    // â”€â”€ Accept â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_accept_creates_conversation_and_marks_request_accepted(): void
    {
        Event::fake();

        $sender   = User::factory()->active()->create();
        $receiver = User::factory()->active()->create();

        $req = ChatRequest::create([
            'sender_id'   => $sender->id,
            'receiver_id' => $receiver->id,
            'status'      => 0,
            'expires_at'  => now()->addDays(30),
        ]);

        $this->actingAs($receiver)->postJson("/api/chat-requests/{$req->id}/accept")
            ->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonStructure(['data' => ['conversation_id']]);

        $this->assertDatabaseHas('chat_requests', ['id' => $req->id, 'status' => 1]);
        $this->assertDatabaseHas('conversations', ['origin' => 'request']);
    }

    public function test_accept_returns_404_when_request_not_addressed_to_user(): void
    {
        $sender   = User::factory()->active()->create();
        $receiver = User::factory()->active()->create();
        $stranger = User::factory()->active()->create();

        $req = ChatRequest::create([
            'sender_id'   => $sender->id,
            'receiver_id' => $receiver->id,
            'status'      => 0,
            'expires_at'  => now()->addDays(30),
        ]);

        $this->actingAs($stranger)->postJson("/api/chat-requests/{$req->id}/accept")
            ->assertStatus(404);
    }

    // â”€â”€ Reject â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_reject_sets_request_status_to_rejected(): void
    {
        $sender   = User::factory()->active()->create();
        $receiver = User::factory()->active()->create();

        $req = ChatRequest::create([
            'sender_id'   => $sender->id,
            'receiver_id' => $receiver->id,
            'status'      => 0,
            'expires_at'  => now()->addDays(30),
        ]);

        $this->actingAs($receiver)->postJson("/api/chat-requests/{$req->id}/reject")
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('chat_requests', ['id' => $req->id, 'status' => 2]);
    }

    public function test_reject_returns_404_when_request_not_addressed_to_user(): void
    {
        $sender   = User::factory()->active()->create();
        $receiver = User::factory()->active()->create();
        $stranger = User::factory()->active()->create();

        $req = ChatRequest::create([
            'sender_id'   => $sender->id,
            'receiver_id' => $receiver->id,
            'status'      => 0,
            'expires_at'  => now()->addDays(30),
        ]);

        $this->actingAs($stranger)->postJson("/api/chat-requests/{$req->id}/reject")
            ->assertStatus(404);
    }
}
