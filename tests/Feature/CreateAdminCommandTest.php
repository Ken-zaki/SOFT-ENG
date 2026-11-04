<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_an_admin_with_a_hidden_password_prompt(): void
    {
        $this->artisan('sinag:create-admin', ['email' => 'admin@example.com', 'name' => 'System Admin'])
            ->expectsQuestion('Password', 'a-secure-password')
            ->assertSuccessful();

        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $this->assertSame('System Admin', $user->name);
        $this->assertSame('admin', $user->role);
        $this->assertTrue(Hash::check('a-secure-password', $user->password));
    }

    public function test_it_updates_an_existing_user_to_admin(): void
    {
        $user = User::factory()->create(['email' => 'staff@example.com', 'role' => 'staff']);
        $originalName = $user->name;

        $this->artisan('sinag:create-admin', ['email' => $user->email])
            ->expectsQuestion('Password', 'another-secure-password')
            ->assertSuccessful();

        $user->refresh();
        $this->assertSame('admin', $user->role);
        $this->assertSame($originalName, $user->name);
        $this->assertTrue(Hash::check('another-secure-password', $user->password));
    }
}
