<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Tests\TestCase;

class ConversationTest extends TestCase
{
    private function makeConversation(User $a, User $b, array $attrs = []): Conversation
    {
        [$u1, $u2] = $a->id < $b->id ? [$a->id, $b->id] : [$b->id, $a->id];
        return Conversation::create(array_merge([
            'user1_id' => $u1,
            'user2_id' => $u2,
            'origin'   => 'request',
        ], $attrs));
    }

    // â”€â”€ Index â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_index_returns_conversations_the_user_belongs_to(): void
    {
        $user      = User::factory()->active()->create();
        $other1    = User::factory()->active()->create();
        $other2    = User::factory()->active()->create();
        $stranger1 = User::factory()->active()->create();
        $stranger2 = User::factory()->active()->create();

        $this->makeConversation($user, $other1);
        $this->makeConversation($user, $other2);
        $this->makeConversation($stranger1, $stranger2);

        $response = $this->actingAs($user)->getJson('/api/conversations');

        $response->assertStatus(200)->assertJson(['success' => true]);
        $this->assertCount(2, $response->json('data'));
    }

    public function test_index_excludes_disconnected_conversations(): void
    {
        $user   = User::factory()->active()->create();
        $active = User::factory()->active()->create();
        $disc   = User::factory()->active()->create();

        $this->makeConversation($user, $active);
        $this->makeConversation($user, $disc, ['disconnected_at' => now()]);

        $response = $this->actingAs($user)->getJson('/api/conversations');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data'));
    }

    public function test_index_returns_correct_other_user(): void
    {
        $user  = User::factory()->active()->create();
        $other = User::factory()->active()->create(['name' => 'Charlie']);

        $this->makeConversation($user, $other);

        $conv = $this->actingAs($user)->getJson('/api/conversations')->json('data.0');

        $this->assertEquals('Charlie', $conv['other_user']['name']);
    }

    public function test_index_includes_unread_count(): void
    {
        $user  = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->makeConversation($user, $other);

        Message::factory()->count(3)->create([
            'conversation_id' => $conv->id,
            'sender_id'       => $other->id,
            'read_at'         => null,
        ]);

        $data = $this->actingAs($user)->getJson('/api/conversations')->json('data.0');

        $this->assertEquals(3, $data['unread_count']);
    }

    public function test_index_requires_authentication(): void
    {
        $this->getJson('/api/conversations')->assertStatus(401);
    }

    // â”€â”€ Show â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_show_returns_conversation_for_participant(): void
    {
        $user  = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->makeConversation($user, $other);

        $this->actingAs($user)->getJson("/api/conversations/{$conv->id}")
            ->assertStatus(200)
            ->assertJson(['success' => true, 'data' => ['id' => $conv->id]]);
    }

    public function test_show_returns_403_for_non_participant(): void
    {
        $user  = User::factory()->active()->create();
        $a     = User::factory()->active()->create();
        $b     = User::factory()->active()->create();
        $conv  = $this->makeConversation($a, $b);

        $this->actingAs($user)->getJson("/api/conversations/{$conv->id}")
            ->assertStatus(403)
            ->assertJson(['success' => false, 'code' => 'UNAUTHORIZED']);
    }

    public function test_show_returns_404_for_nonexistent_conversation(): void
    {
        $user = User::factory()->active()->create();

        $this->actingAs($user)->getJson('/api/conversations/99999')
            ->assertStatus(404);
    }

    // â”€â”€ Store (admin only) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_admin_can_create_conversation_with_a_user(): void
    {
        $admin = User::factory()->admin()->create();
        $other = User::factory()->active()->create();

        $this->actingAs($admin)->postJson('/api/conversations', ['user_id' => $other->id])
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('conversations', ['origin' => 'admin']);
    }

    public function test_admin_create_conversation_is_idempotent(): void
    {
        $admin = User::factory()->admin()->create();
        $other = User::factory()->active()->create();

        $this->actingAs($admin)->postJson('/api/conversations', ['user_id' => $other->id]);
        $this->actingAs($admin)->postJson('/api/conversations', ['user_id' => $other->id]);

        $this->assertDatabaseCount('conversations', 1);
    }

    public function test_chat_user_cannot_create_conversation(): void
    {
        $user  = User::factory()->active()->create();
        $other = User::factory()->active()->create();

        $this->actingAs($user)->postJson('/api/conversations', ['user_id' => $other->id])
            ->assertStatus(403);
    }

    // ── Block / unblock round trip ──────────────────────────────────────────────

    public function test_unblock_reopens_the_conversation(): void
    {
        $user  = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->makeConversation($user, $other);

        $this->actingAs($user)->postJson("/api/conversations/{$conv->id}/block")
            ->assertStatus(200);
        $this->assertNotNull($conv->fresh()->disconnected_at);

        $this->actingAs($user)->postJson("/api/conversations/{$conv->id}/unblock")
            ->assertStatus(200);

        // Unblocking must clear disconnected_at, otherwise the thread stays
        // CONV_CLOSED and vanishes from both sidebars permanently.
        $this->assertNull($conv->fresh()->disconnected_at);

        $this->actingAs($other)->postJson("/api/conversations/{$conv->id}/messages", [
            'type' => 'text',
            'body' => 'back in business',
        ])->assertStatus(200);
    }

    public function test_unblock_keeps_conversation_closed_while_other_side_still_blocks(): void
    {
        $user  = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->makeConversation($user, $other);

        // Both sides block each other.
        $this->actingAs($user)->postJson("/api/conversations/{$conv->id}/block")->assertStatus(200);
        $this->actingAs($other)->postJson("/api/conversations/{$conv->id}/block")->assertStatus(200);

        // Only one side lifts their block — the conversation must stay closed.
        $this->actingAs($user)->postJson("/api/conversations/{$conv->id}/unblock")
            ->assertStatus(200);

        $this->assertNotNull($conv->fresh()->disconnected_at);
    }
}
