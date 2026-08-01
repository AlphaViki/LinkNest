<?php

namespace Tests\Unit;

use App\Models\User;
use Tests\TestCase;

class UserModelTest extends TestCase
{
    // â”€â”€ Role helpers â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_is_admin_returns_true_for_admin_role(): void
    {
        $user = User::factory()->admin()->make();
        $this->assertTrue($user->isAdmin());
    }

    public function test_is_admin_returns_false_for_chat_user_role(): void
    {
        $user = User::factory()->active()->make();
        $this->assertFalse($user->isAdmin());
    }

    // â”€â”€ Status helpers â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_is_active_returns_true_when_status_is_active(): void
    {
        $user = User::factory()->active()->make();
        $this->assertTrue($user->isActive());
    }

    public function test_is_active_returns_false_for_pending_status(): void
    {
        $user = User::factory()->pending()->make();
        $this->assertFalse($user->isActive());
    }

    public function test_is_active_returns_false_for_deactivated_status(): void
    {
        $user = User::factory()->deactivated()->make();
        $this->assertFalse($user->isActive());
    }

    // â”€â”€ Online detection â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_is_online_returns_true_when_last_seen_within_5_minutes(): void
    {
        $user = User::factory()->active()->make(['last_seen_at' => now()->subMinutes(2)]);
        $this->assertTrue($user->isOnline());
    }

    public function test_is_online_returns_false_when_last_seen_over_5_minutes_ago(): void
    {
        $user = User::factory()->active()->make(['last_seen_at' => now()->subMinutes(10)]);
        $this->assertFalse($user->isOnline());
    }

    public function test_is_online_returns_false_when_last_seen_is_null(): void
    {
        $user = User::factory()->active()->make(['last_seen_at' => null]);
        $this->assertFalse($user->isOnline());
    }

    public function test_is_online_appended_attribute_matches_method(): void
    {
        $user = User::factory()->active()->make(['last_seen_at' => now()->subMinutes(1)]);
        $this->assertEquals($user->isOnline(), $user->is_online);
    }

    // â”€â”€ Avatar URL â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_avatar_url_returns_ui_avatars_when_no_avatar_set(): void
    {
        $user = User::factory()->active()->make(['avatar' => null, 'name' => 'John Doe']);
        $this->assertStringContainsString('ui-avatars.com', $user->avatar_url);
    }

    public function test_avatar_url_encodes_user_name_in_url(): void
    {
        $user = User::factory()->active()->make(['avatar' => null, 'name' => 'Jane Smith']);
        $this->assertStringContainsString(urlencode('Jane Smith'), $user->avatar_url);
    }

    // â”€â”€ Status constants â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_status_constants_have_correct_integer_values(): void
    {
        $this->assertSame(0, User::STATUS_INVITED);
        $this->assertSame(1, User::STATUS_PENDING);
        $this->assertSame(2, User::STATUS_ACTIVE);
        $this->assertSame(3, User::STATUS_DEACTIVATED);
        $this->assertSame(4, User::STATUS_REJECTED);
    }

    public function test_status_constants_are_all_unique(): void
    {
        $constants = [
            User::STATUS_INVITED,
            User::STATUS_PENDING,
            User::STATUS_ACTIVE,
            User::STATUS_DEACTIVATED,
            User::STATUS_REJECTED,
        ];

        $this->assertCount(count($constants), array_unique($constants));
    }

    // â”€â”€ Relationships â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_user_has_otps_relationship(): void
    {
        $user = User::factory()->active()->create();
        $this->assertInstanceOf(\Illuminate\Database\Eloquent\Relations\HasMany::class, $user->otps());
    }

    public function test_user_has_device_trusts_relationship(): void
    {
        $user = User::factory()->active()->create();
        $this->assertInstanceOf(\Illuminate\Database\Eloquent\Relations\HasMany::class, $user->deviceTrusts());
    }

    public function test_user_has_sent_invites_relationship(): void
    {
        $user = User::factory()->active()->create();
        $this->assertInstanceOf(\Illuminate\Database\Eloquent\Relations\HasMany::class, $user->sentInvites());
    }

    public function test_user_has_sent_chat_requests_relationship(): void
    {
        $user = User::factory()->active()->create();
        $this->assertInstanceOf(\Illuminate\Database\Eloquent\Relations\HasMany::class, $user->sentChatRequests());
    }

    public function test_user_has_received_chat_requests_relationship(): void
    {
        $user = User::factory()->active()->create();
        $this->assertInstanceOf(\Illuminate\Database\Eloquent\Relations\HasMany::class, $user->receivedChatRequests());
    }

    public function test_password_is_hidden_in_serialisation(): void
    {
        $user = User::factory()->active()->make();
        $this->assertArrayNotHasKey('password', $user->toArray());
    }
}
