<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class MessageTest extends TestCase
{
    private function makeConversation(User $a, User $b): Conversation
    {
        [$u1, $u2] = $a->id < $b->id ? [$a->id, $b->id] : [$b->id, $a->id];
        return Conversation::create([
            'user1_id' => $u1,
            'user2_id' => $u2,
            'origin'   => 'request',
        ]);
    }

    // â”€â”€ Index â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_index_returns_messages_for_participant(): void
    {
        $user  = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->makeConversation($user, $other);

        Message::factory()->count(5)->create([
            'conversation_id' => $conv->id,
            'sender_id'       => $user->id,
        ]);

        $response = $this->actingAs($user)->getJson("/api/conversations/{$conv->id}/messages");

        $response->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonStructure(['data', 'meta' => ['next_cursor', 'has_more']]);

        $this->assertCount(5, $response->json('data'));
    }

    public function test_index_returns_403_for_non_participant(): void
    {
        $user = User::factory()->active()->create();
        $a    = User::factory()->active()->create();
        $b    = User::factory()->active()->create();
        $conv = $this->makeConversation($a, $b);

        $this->actingAs($user)->getJson("/api/conversations/{$conv->id}/messages")
            ->assertStatus(403);
    }

    public function test_index_limits_to_50_messages_by_default(): void
    {
        $user  = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->makeConversation($user, $other);

        for ($i = 0; $i < 60; $i++) {
            Message::factory()->create([
                'conversation_id' => $conv->id,
                'sender_id'       => $user->id,
            ]);
        }

        $response = $this->actingAs($user)->getJson("/api/conversations/{$conv->id}/messages");

        $this->assertCount(50, $response->json('data'));
        $this->assertTrue($response->json('meta.has_more'));
    }

    public function test_index_with_before_cursor_returns_older_messages(): void
    {
        $user  = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->makeConversation($user, $other);

        $messages = [];
        for ($i = 0; $i < 10; $i++) {
            $messages[] = Message::factory()->create([
                'conversation_id' => $conv->id,
                'sender_id'       => $user->id,
            ]);
        }

        $cursor = $messages[5]->id;

        $data = $this->actingAs($user)
            ->getJson("/api/conversations/{$conv->id}/messages?before={$cursor}")
            ->json('data');

        foreach ($data as $msg) {
            $this->assertLessThan($cursor, $msg['id']);
        }
    }

    public function test_index_with_after_cursor_returns_newer_messages(): void
    {
        $user  = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->makeConversation($user, $other);

        $messages = [];
        for ($i = 0; $i < 5; $i++) {
            $messages[] = Message::factory()->create([
                'conversation_id' => $conv->id,
                'sender_id'       => $user->id,
            ]);
        }

        $cursor = $messages[0]->id;

        $data = $this->actingAs($user)
            ->getJson("/api/conversations/{$conv->id}/messages?after={$cursor}")
            ->json('data');

        foreach ($data as $msg) {
            $this->assertGreaterThan($cursor, $msg['id']);
        }
    }

    public function test_index_includes_soft_deleted_messages_as_tombstones(): void
    {
        $user  = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->makeConversation($user, $other);

        $msg = Message::factory()->create([
            'conversation_id' => $conv->id,
            'sender_id'       => $user->id,
            'body'            => 'Hello',
        ]);
        $msg->delete();

        $data = $this->actingAs($user)
            ->getJson("/api/conversations/{$conv->id}/messages")
            ->json('data');

        $deleted = collect($data)->firstWhere('id', $msg->id);
        $this->assertNotNull($deleted);
        $this->assertNull($deleted['body']);
        $this->assertTrue($deleted['is_deleted']);
    }

    // â”€â”€ Store â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_store_creates_text_message_for_participant(): void
    {
        Event::fake();

        $user  = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->makeConversation($user, $other);

        $this->actingAs($user)->postJson("/api/conversations/{$conv->id}/messages", [
            'type' => 'text',
            'body' => 'Hello there!',
        ])
            ->assertStatus(200)
            ->assertJson(['success' => true, 'data' => [
                'body'      => 'Hello there!',
                'sender_id' => $user->id,
            ]]);

        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conv->id,
            'sender_id'       => $user->id,
            'body'            => 'Hello there!',
        ]);
    }

    public function test_store_returns_403_for_non_participant(): void
    {
        Event::fake();

        $user = User::factory()->active()->create();
        $a    = User::factory()->active()->create();
        $b    = User::factory()->active()->create();
        $conv = $this->makeConversation($a, $b);

        $this->actingAs($user)->postJson("/api/conversations/{$conv->id}/messages", [
            'type' => 'text',
            'body' => 'Hello!',
        ])->assertStatus(403);
    }

    public function test_store_rejects_body_exceeding_5000_chars(): void
    {
        $user  = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->makeConversation($user, $other);

        $this->actingAs($user)->postJson("/api/conversations/{$conv->id}/messages", [
            'type' => 'text',
            'body' => str_repeat('a', 5001),
        ])->assertStatus(422);
    }

    public function test_store_requires_type_to_be_text(): void
    {
        $user  = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->makeConversation($user, $other);

        $this->actingAs($user)->postJson("/api/conversations/{$conv->id}/messages", [
            'type' => 'image',
            'body' => 'some file',
        ])->assertStatus(422);
    }

    // â”€â”€ Mark Read â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_mark_read_clears_unread_messages_from_other_user(): void
    {
        Event::fake();

        $user  = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->makeConversation($user, $other);

        Message::factory()->count(3)->create([
            'conversation_id' => $conv->id,
            'sender_id'       => $other->id,
            'read_at'         => null,
        ]);

        $this->actingAs($user)->postJson("/api/conversations/{$conv->id}/messages/read")
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $unread = Message::where('conversation_id', $conv->id)
            ->where('sender_id', $other->id)
            ->whereNull('read_at')
            ->count();

        $this->assertEquals(0, $unread);
    }

    public function test_mark_read_does_not_affect_own_messages(): void
    {
        Event::fake();

        $user  = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->makeConversation($user, $other);

        // Own unread messages should be unaffected
        $msg = Message::factory()->create([
            'conversation_id' => $conv->id,
            'sender_id'       => $user->id,
            'read_at'         => null,
        ]);

        $this->actingAs($user)->postJson("/api/conversations/{$conv->id}/messages/read");

        $this->assertNull(Message::find($msg->id)->read_at);
    }

    // â”€â”€ Mark Delivered â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_mark_delivered_sets_delivered_at_for_recipient(): void
    {
        Event::fake();

        $sender    = User::factory()->active()->create();
        $recipient = User::factory()->active()->create();
        $conv      = $this->makeConversation($sender, $recipient);

        $message = Message::factory()->create([
            'conversation_id' => $conv->id,
            'sender_id'       => $sender->id,
            'delivered_at'    => null,
        ]);

        $this->actingAs($recipient)->postJson("/api/messages/{$message->id}/delivered")
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertNotNull(Message::find($message->id)->delivered_at);
    }

    public function test_mark_delivered_is_idempotent(): void
    {
        Event::fake();

        $sender    = User::factory()->active()->create();
        $recipient = User::factory()->active()->create();
        $conv      = $this->makeConversation($sender, $recipient);

        $message = Message::factory()->create([
            'conversation_id' => $conv->id,
            'sender_id'       => $sender->id,
            'delivered_at'    => now()->subSeconds(5),
        ]);

        $this->actingAs($recipient)->postJson("/api/messages/{$message->id}/delivered")
            ->assertStatus(200);
    }

    public function test_mark_delivered_returns_403_for_sender(): void
    {
        Event::fake();

        $sender    = User::factory()->active()->create();
        $recipient = User::factory()->active()->create();
        $conv      = $this->makeConversation($sender, $recipient);

        $message = Message::factory()->create([
            'conversation_id' => $conv->id,
            'sender_id'       => $sender->id,
        ]);

        $this->actingAs($sender)->postJson("/api/messages/{$message->id}/delivered")
            ->assertStatus(403);
    }
}
