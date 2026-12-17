<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AvatarTest extends TestCase
{
    use RefreshDatabase;

    public function test_uploaded_avatar_can_be_opened_through_its_link_only(): void
    {
        // Not Storage::fake(): the link itself is what is being tested.
        config(['filesystems.default' => 'local']);
        $user = User::factory()->active()->create();

        $url = $this->actingAs($user)
            ->post('/api/profile/avatar', ['avatar' => UploadedFile::fake()->image('me.jpg', 64, 64)])
            ->assertOk()
            ->json('data.avatar_url');

        try {
            $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
            $this->get(strtok($url, '?'))->assertForbidden();
        } finally {
            Storage::disk('local')->delete($user->fresh()->avatar);
        }
    }
}
