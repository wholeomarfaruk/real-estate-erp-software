<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AssignPermissionSeeder;
use Database\Seeders\PanelSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_install_gets_only_the_superadmin(): void
    {
        $this->seed([PermissionSeeder::class, PanelSeeder::class, UserSeeder::class, AssignPermissionSeeder::class]);

        $user = User::query()->sole();
        $this->assertSame('superadmin@gmail.com', $user->email);
        $this->assertTrue($user->hasRole('superadmin'));
        $this->assertTrue(Hash::check('password', $user->password));
        $this->assertTrue($user->panels()->where('slug', 'admin')->exists());
    }

    public function test_existing_accounts_are_not_changed(): void
    {
        $staff = User::factory()->create(['email' => 'admin@gmail.com', 'name' => 'Real Person']);
        $super = User::factory()->create(['email' => 'superadmin@gmail.com', 'password' => bcrypt('own-secret')]);

        $this->seed([PermissionSeeder::class, PanelSeeder::class, UserSeeder::class, AssignPermissionSeeder::class]);

        $this->assertSame(2, User::query()->count());
        $this->assertSame('Real Person', $staff->fresh()->name);
        $this->assertCount(0, $staff->fresh()->roles);
        $this->assertTrue(Hash::check('own-secret', $super->fresh()->password));
    }
}
