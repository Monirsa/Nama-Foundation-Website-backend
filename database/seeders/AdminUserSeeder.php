<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        // Create default admin user
        User::updateOrCreate(
            ['email' => 'admin@foundation.com'],
            [
                'name' => 'Admin',
                'password' => Hash::make('passw0rdnama'),
                'is_admin' => true,
            ]
        );

        // Create test admin user
        User::updateOrCreate(
            ['email' => 'admin@namafoundation.org'],
            [
                'name' => 'Nama Admin',
                'password' => Hash::make('passw0rdnama'),
                'is_admin' => true,
            ]
        );
    }
}
