<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->firstOrCreate(
            ['email' => env('ADMIN_EMAIL', 'admin@kampus.test')],
            [
                'name' => env('ADMIN_NAME', 'Admin Organisasi'),
                'password' => env('ADMIN_PASSWORD', 'ubah-kata-sandi-ini'),
                'role' => User::ROLE_ADMIN,
                'is_active' => true,
            ]
        );
    }
}