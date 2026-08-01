<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\User;

class AdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        User::firstOrCreate(
            ['email' => 'vigneshvikram54@gmail.com'],
            [
                'name' => 'System Admin',
                'password' => 'password', // hashed automatically by the model's 'hashed' cast — change before production
                'role' => 'admin',
                'status' => User::STATUS_ACTIVE,
            ]
        );
    }
}
