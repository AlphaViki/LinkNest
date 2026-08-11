<?php

namespace Tests\Feature;

use App\Events\MessageDelivered;
use App\Events\MessageRead;
use App\Events\MessageSent;
use App\Events\ReactionUpdated;
use App\Events\UserTyping;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Verifies the correct realtime events are dispatched on each write path.
 * (dispatchRealtime routes through event(), so Event::fake() still records them.)
 */
class BroadcastTest extends TestCase
{
    private function conversation(User $a, User $b): Conversation
    {
        [$u1, $u2] = $a->id < $b->id ? [$a->id, $b->id] : [$b->id, $a->id];
        return Conversation::create(['user1_id' => $u1, 'user2_id' => $u2, 'origin' => 'request']);
    }

    public function test_sending_a_message_dispatches_message_sent(): void
    {
        Event::fake();
        $me    = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->conversation($me, $other);

        $this->actingAs($me)->postJson("/api/conversations/{$conv->id}/messages", [
            'type' => 'text', 'body' => 'hi',
        ])->assertStatus(200);

        Event::assertDispatched(MessageSent::class, fn($e) => $e->message->conversation_id === $conv->id);
    }

    public function test_marking_read_dispatches_message_read(): void
    {
        Event::fake();
        $me    = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->conversation($me, $other);
        Message::factory()->create(['conversation_id' => $conv->id, 'sender_id' => $other->id, 'read_at' => null]);

        $this->actingAs($me)->postJson("/api/conversations/{$conv->id}/messages/read")->assertStatus(200);

        Event::assertDispatched(MessageRead::class);
    }

    public function test_marking_read_with_nothing_unread_does_not_broadcast(): void
    {
        Event::fake();
        $me    = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->conversation($me, $other);
        // Only my own message — nothing unread from the other user.
        Message::factory()->create(['conversation_id' => $conv->id, 'sender_id' => $me->id]);

        $this->actingAs($me)->postJson("/api/conversations/{$conv->id}/messages/read")->assertStatus(200);

        Event::assertNotDispatched(MessageRead::class);
    }

    public function test_marking_delivered_dispatches_message_delivered(): void
    {
        Event::fake();
        $sender    = User::factory()->active()->create();
        $recipient = User::factory()->active()->create();
        $conv      = $this->conversation($sender, $recipient);
        $msg = Message::factory()->create([
            'conversation_id' => $conv->id, 'sender_id' => $sender->id, 'delivered_at' => null,
        ]);

        $this->actingAs($recipient)->postJson("/api/messages/{$msg->id}/delivered")->assertStatus(200);

        Event::assertDispatched(MessageDelivered::class);
    }

    public function test_reacting_dispatches_reaction_updated(): void
    {
        Event::fake();
        $me    = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->conversation($me, $other);
        $msg   = Message::factory()->create(['conversation_id' => $conv->id, 'sender_id' => $other->id]);

        $this->actingAs($me)->postJson("/api/messages/{$msg->id}/reactions", ['emoji' => '🔥'])
            ->assertStatus(200);

        Event::assertDispatched(ReactionUpdated::class);
    }

    public function test_typing_dispatches_user_typing(): void
    {
        Event::fake();
        $me    = User::factory()->active()->create();
        $other = User::factory()->active()->create();
        $conv  = $this->conversation($me, $other);

        $this->actingAs($me)->postJson("/api/conversations/{$conv->id}/typing")->assertStatus(200);

        Event::assertDispatched(UserTyping::class, fn($e) => $e->conversationId === $conv->id);
    }

    public function test_non_participant_cannot_trigger_typing_broadcast(): void
    {
        Event::fake();
        $outsider = User::factory()->active()->create();
        $a        = User::factory()->active()->create();
        $b        = User::factory()->active()->create();
        $conv     = $this->conversation($a, $b);

        $this->actingAs($outsider)->postJson("/api/conversations/{$conv->id}/typing")->assertStatus(403);

        Event::assertNotDispatched(UserTyping::class);
    }
}
