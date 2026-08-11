<?php

namespace Database\Seeders;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Database\Seeder;

class TestChatUserSeeder extends Seeder
{
    /**
     * Creates a normal chat user for local testing and pre-links them with the
     * admin in a conversation so admin <-> user chat can be tested immediately.
     */
    public function run(): void
    {
        $user = User::firstOrCreate(
            ['email' => 'cleverfuzerelopro@gmail.com'],
            [
                'name'     => 'Clever Fuze',
                'password' => 'Password@123', // hashed automatically by the model's 'hashed' cast
                'role'     => 'chat_user',
                'status'   => User::STATUS_ACTIVE,
            ]
        );

        $admin = User::where('email', 'vigneshvikram54@gmail.com')->where('role', 'admin')->first();

        if ($admin) {
            Conversation::between($admin->id, $user->id, 'admin');
            $this->command?->info("Linked '{$user->email}' with admin '{$admin->email}' in a conversation.");
        } else {
            $this->command?->warn('Admin user not found — run AdminSeeder first. User created but not linked.');
        }
    }
}
