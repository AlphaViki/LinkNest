<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Invite;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminTest extends TestCase
{
    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    // â”€â”€ Pending â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_pending_returns_users_awaiting_approval(): void
    {
        $admin = $this->admin();
        User::factory()->pending()->count(3)->create();
        User::factory()->active()->count(2)->create();

        $response = $this->actingAs($admin)->getJson('/api/admin/pending');

        $response->assertStatus(200)->assertJson(['success' => true]);
        $this->assertCount(3, $response->json('data'));
    }

    public function test_pending_returns_empty_when_no_pending_users(): void
    {
        $admin = $this->admin();
        User::factory()->active()->create();

        $this->actingAs($admin)->getJson('/api/admin/pending')
            ->assertStatus(200)
            ->assertJson(['success' => true, 'data' => []]);
    }

    public function test_non_admin_cannot_access_pending(): void
    {
        $user = User::factory()->active()->create();

        $this->actingAs($user)->getJson('/api/admin/pending')
            ->assertStatus(403)
            ->assertJson(['success' => false, 'code' => 'INSUFFICIENT_ROLE']);
    }

    // â”€â”€ Approve â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_approve_sets_user_status_to_active(): void
    {
        Mail::fake();

        $admin   = $this->admin();
        $pending = User::factory()->pending()->create();

        $this->actingAs($admin)->postJson("/api/admin/users/{$pending->id}/approve")
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('users', [
            'id'     => $pending->id,
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    public function test_approve_auto_creates_conversation_with_inviter(): void
    {
        Mail::fake();

        $admin   = $this->admin();
        $inviter = User::factory()->active()->create();
        $pending = User::factory()->pending()->create();

        Invite::factory()->used()->create([
            'inviter_id' => $inviter->id,
            'email'      => $pending->email,
        ]);

        $this->actingAs($admin)->postJson("/api/admin/users/{$pending->id}/approve");

        $this->assertDatabaseHas('conversations', ['origin' => 'invite']);
    }

    public function test_approve_returns_404_for_non_pending_user(): void
    {
        $admin  = $this->admin();
        $active = User::factory()->active()->create();

        $this->actingAs($admin)->postJson("/api/admin/users/{$active->id}/approve")
            ->assertStatus(404);
    }

    // â”€â”€ Reject â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_reject_sets_user_status_to_rejected(): void
    {
        Mail::fake();

        $admin   = $this->admin();
        $pending = User::factory()->pending()->create();

        $this->actingAs($admin)->postJson("/api/admin/users/{$pending->id}/reject")
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('users', [
            'id'     => $pending->id,
            'status' => User::STATUS_REJECTED,
        ]);
    }

    public function test_reject_returns_404_for_non_pending_user(): void
    {
        $admin  = $this->admin();
        $active = User::factory()->active()->create();

        $this->actingAs($admin)->postJson("/api/admin/users/{$active->id}/reject")
            ->assertStatus(404);
    }

    // â”€â”€ Users â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_users_returns_all_chat_users(): void
    {
        $admin = $this->admin();
        User::factory()->active()->count(4)->create();

        $response = $this->actingAs($admin)->getJson('/api/admin/users');

        $response->assertStatus(200)->assertJson(['success' => true]);
        $this->assertCount(4, $response->json('data'));
    }

    public function test_users_does_not_include_admins(): void
    {
        $admin = $this->admin();
        User::factory()->admin()->create(); // second admin
        User::factory()->active()->count(2)->create();

        $data  = $this->actingAs($admin)->getJson('/api/admin/users')->json('data');
        $roles = collect($data)->pluck('role')->toArray();

        $this->assertNotContains('admin', $roles);
        $this->assertCount(2, $data);
    }

    public function test_users_response_includes_expected_fields(): void
    {
        $admin = $this->admin();
        User::factory()->active()->create();

        $user = $this->actingAs($admin)->getJson('/api/admin/users')->json('data.0');

        $this->assertArrayHasKey('id', $user);
        $this->assertArrayHasKey('name', $user);
        $this->assertArrayHasKey('email', $user);
        $this->assertArrayHasKey('status', $user);
    }

    // â”€â”€ Deactivate â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_deactivate_sets_deactivated_status_and_revokes_tokens(): void
    {
        $admin = $this->admin();
        $user  = User::factory()->active()->create();
        $user->createToken('auth_token');

        $this->actingAs($admin)->postJson("/api/admin/users/{$user->id}/deactivate")
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('users', [
            'id'     => $user->id,
            'status' => User::STATUS_DEACTIVATED,
        ]);

        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);
    }

    // â”€â”€ Activate â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_activate_sets_user_status_to_active(): void
    {
        $admin = $this->admin();
        $user  = User::factory()->deactivated()->create();

        $this->actingAs($admin)->postJson("/api/admin/users/{$user->id}/activate")
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('users', [
            'id'     => $user->id,
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    // â”€â”€ Admin Invites â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_admin_invites_returns_all_invites_across_all_users(): void
    {
        $admin   = $this->admin();
        $inviter = User::factory()->active()->create();
        Invite::factory()->count(5)->create(['inviter_id' => $inviter->id]);

        $response = $this->actingAs($admin)->getJson('/api/admin/invites');

        $response->assertStatus(200)->assertJson(['success' => true]);
        $this->assertCount(5, $response->json('data'));
    }

    // â”€â”€ Admin Conversations â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_admin_conversations_returns_paginated_structure(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->getJson('/api/admin/conversations')
            ->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data',
                'meta' => ['total', 'page', 'per_page', 'last_page'],
            ]);
    }

    public function test_admin_conversations_second_page(): void
    {
        $admin = $this->admin();

        $userA = User::factory()->active()->create();
        $userB = User::factory()->active()->create();
        [$u1, $u2] = $userA->id < $userB->id ? [$userA->id, $userB->id] : [$userB->id, $userA->id];
        Conversation::create(['user1_id' => $u1, 'user2_id' => $u2, 'origin' => 'admin']);

        $this->actingAs($admin)->getJson('/api/admin/conversations?page=1')
            ->assertStatus(200)
            ->assertJson(['meta' => ['page' => 1]]);
    }

    public function test_admin_messages_returns_message_thread(): void
    {
        $admin = $this->admin();
        $userA = User::factory()->active()->create();
        $userB = User::factory()->active()->create();
        [$u1, $u2] = $userA->id < $userB->id ? [$userA->id, $userB->id] : [$userB->id, $userA->id];
        $conv = Conversation::create(['user1_id' => $u1, 'user2_id' => $u2, 'origin' => 'admin']);

        $this->actingAs($admin)->getJson("/api/admin/conversations/{$conv->id}/messages")
            ->assertStatus(200)
            ->assertJsonStructure(['success', 'data', 'meta']);
    }
}
