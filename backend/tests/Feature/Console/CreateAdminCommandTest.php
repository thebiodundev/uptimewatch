<?php

namespace Tests\Feature\Console;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_initial_administrator_with_hashed_password(): void
    {
        $this->artisan('uptimewatch:create-admin')
            ->expectsQuestion('Administrator name', 'Alex Admin')
            ->expectsQuestion('Administrator email', 'Admin@Example.com')
            ->expectsQuestion('Password (minimum 10 characters)', 'SuperSecretPass123!')
            ->expectsQuestion('Confirm password', 'SuperSecretPass123!')
            ->expectsOutputToContain('Administrator account created successfully.')
            ->assertExitCode(0);

        $this->assertDatabaseCount('users', 1);

        $admin = User::query()->firstOrFail();
        $this->assertSame('Alex Admin', $admin->name);
        $this->assertSame('admin@example.com', $admin->email);
        $this->assertNotSame('SuperSecretPass123!', $admin->password);
        $this->assertTrue(Hash::check('SuperSecretPass123!', $admin->password));
    }

    public function test_prevents_creating_a_second_administrator_account(): void
    {
        User::factory()->create([
            'email' => 'existing@example.com',
        ]);

        $this->artisan('uptimewatch:create-admin')
            ->expectsOutputToContain('An administrator account already exists.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_rejects_mismatched_password_confirmation(): void
    {
        $this->artisan('uptimewatch:create-admin')
            ->expectsQuestion('Administrator name', 'Alex Admin')
            ->expectsQuestion('Administrator email', 'admin@example.com')
            ->expectsQuestion('Password (minimum 10 characters)', 'SuperSecretPass123!')
            ->expectsQuestion('Confirm password', 'DifferentPassword123!')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_rejects_short_password(): void
    {
        $this->artisan('uptimewatch:create-admin')
            ->expectsQuestion('Administrator name', 'Alex Admin')
            ->expectsQuestion('Administrator email', 'admin@example.com')
            ->expectsQuestion('Password (minimum 10 characters)', 'short')
            ->expectsQuestion('Confirm password', 'short')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);
    }
}
