<?php

namespace Tests\Feature;

use App\Models\Invite;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class InviteTest extends TestCase
{
    // â”€â”€ Store â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_active_user_can_send_invite(): void
    {
        Mail::fake();

        $user = User::factory()->active()->create();

        $this->actingAs($user)->postJson('/api/invites', ['email' => 'friend@example.com'])
            ->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonStructure(['data' => ['invite']]);

        $this->assertDatabaseHas('invites', [
            'inviter_id' => $user->id,
            'email'      => 'friend@example.com',
            'status'     => 'pending',
        ]);
    }

    public function test_invite_to_existing_user_returns_422(): void
    {
        $user = User::factory()->active()->create();
        User::factory()->create(['email' => 'existing@example.com']);

        $this->actingAs($user)->postJson('/api/invites', ['email' => 'existing@example.com'])
            ->assertStatus(422)
            ->assertJson(['success' => false, 'code' => 'EMAIL_REGISTERED']);
    }

    public function test_invite_email_is_normalised_to_lowercase(): void
    {
        Mail::fake();

        $user = User::factory()->active()->create();

        $this->actingAs($user)->postJson('/api/invites', ['email' => 'Friend@Example.COM'])
            ->assertStatus(200);

        $this->assertDatabaseHas('invites', ['email' => 'friend@example.com']);
    }

    public function test_resending_to_same_email_cancels_previous_pending_invite(): void
    {
        Mail::fake();

        $user = User::factory()->active()->create();
        $old  = Invite::factory()->create([
            'inviter_id' => $user->id,
            'email'      => 'friend@example.com',
            'status'     => 'pending',
        ]);

        $this->actingAs($user)->postJson('/api/invites', ['email' => 'friend@example.com'])
            ->assertStatus(200);

        $this->assertDatabaseHas('invites', ['id' => $old->id, 'status' => 'expired']);
        $this->assertDatabaseHas('invites', [
            'inviter_id' => $user->id,
            'email'      => 'friend@example.com',
            'status'     => 'pending',
        ]);
    }

    public function test_pending_user_cannot_send_invite(): void
    {
        $user = User::factory()->pending()->create();

        $this->actingAs($user)->postJson('/api/invites', ['email' => 'friend@example.com'])
            ->assertStatus(403)
            ->assertJson(['success' => false, 'code' => 'ACCOUNT_PENDING']);
    }

    public function test_deactivated_user_cannot_send_invite(): void
    {
        $user = User::factory()->deactivated()->create();

        $this->actingAs($user)->postJson('/api/invites', ['email' => 'friend@example.com'])
            ->assertStatus(403)
            ->assertJson(['success' => false, 'code' => 'ACCOUNT_DEACTIVATED']);
    }

    public function test_unauthenticated_user_cannot_send_invite(): void
    {
        $this->postJson('/api/invites', ['email' => 'friend@example.com'])
            ->assertStatus(401);
    }

    public function test_invite_requires_valid_email(): void
    {
        $user = User::factory()->active()->create();

        $this->actingAs($user)->postJson('/api/invites', ['email' => 'not-an-email'])
            ->assertStatus(422);
    }

    // â”€â”€ Index â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_index_returns_only_current_user_invites(): void
    {
        $user  = User::factory()->active()->create();
        $other = User::factory()->active()->create();

        Invite::factory()->count(3)->create(['inviter_id' => $user->id]);
        Invite::factory()->count(2)->create(['inviter_id' => $other->id]);

        $response = $this->actingAs($user)->getJson('/api/invites');

        $response->assertStatus(200)->assertJson(['success' => true]);
        $this->assertCount(3, $response->json('data'));
    }

    public function test_index_returns_empty_array_when_no_invites(): void
    {
        $user = User::factory()->active()->create();

        $this->actingAs($user)->getJson('/api/invites')
            ->assertStatus(200)
            ->assertJson(['success' => true, 'data' => []]);
    }

    // â”€â”€ Destroy â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_user_can_cancel_own_pending_invite(): void
    {
        $user   = User::factory()->active()->create();
        $invite = Invite::factory()->create(['inviter_id' => $user->id, 'status' => 'pending']);

        $this->actingAs($user)->deleteJson("/api/invites/{$invite->id}")
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('invites', ['id' => $invite->id, 'status' => 'expired']);
    }

    public function test_user_cannot_cancel_another_users_invite(): void
    {
        $user   = User::factory()->active()->create();
        $other  = User::factory()->active()->create();
        $invite = Invite::factory()->create(['inviter_id' => $other->id]);

        $this->actingAs($user)->deleteJson("/api/invites/{$invite->id}")
            ->assertStatus(404);
    }

    // â”€â”€ Validate Token â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_validate_token_returns_invite_details(): void
    {
        $inviter = User::factory()->active()->create(['name' => 'Alice']);
        $invite  = Invite::factory()->create(['inviter_id' => $inviter->id]);

        $this->getJson("/api/invites/validate/{$invite->token}")
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data'    => [
                    'email'        => $invite->email,
                    'inviter_name' => 'Alice',
                ],
            ]);
    }

    public function test_validate_token_with_expired_invite_returns_404(): void
    {
        $invite = Invite::factory()->expired()->create();

        $this->getJson("/api/invites/validate/{$invite->token}")
            ->assertStatus(404)
            ->assertJson(['success' => false, 'code' => 'INVITE_INVALID']);
    }

    public function test_validate_token_with_used_invite_returns_404(): void
    {
        $invite = Invite::factory()->used()->create();

        $this->getJson("/api/invites/validate/{$invite->token}")
            ->assertStatus(404)
            ->assertJson(['success' => false, 'code' => 'INVITE_INVALID']);
    }

    public function test_validate_token_with_nonexistent_token_returns_404(): void
    {
        $this->getJson('/api/invites/validate/totally-bogus-token')
            ->assertStatus(404)
            ->assertJson(['success' => false, 'code' => 'INVITE_INVALID']);
    }
}
