<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /** The first login of a new install. An existing account is left as it is, password included. */
    public function run(): void
    {
        User::query()->firstOrCreate(
            ['email' => 'superadmin@gmail.com'],
            ['name' => 'superadmin', 'password' => bcrypt('password')],
        );
    }
}
