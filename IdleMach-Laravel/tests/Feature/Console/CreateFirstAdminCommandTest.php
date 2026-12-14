<?php

namespace Tests\Feature\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateFirstAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_the_first_admin_with_the_correct_role_status_and_hashed_password(): void
    {
        $this->artisan('idlemach:create-admin')
            ->expectsQuestion('Admin name', 'Platform Admin')
            ->expectsQuestion('Admin email', 'Admin@IdleMach.test')
            ->expectsQuestion('Admin password', 'Str0ng!Pass')
            ->expectsQuestion('Confirm admin password', 'Str0ng!Pass')
            ->expectsOutputToContain('Admin account created successfully.')
            ->assertExitCode(Command::SUCCESS);

        $admin = User::query()->where('email', 'admin@idlemach.test')->firstOrFail();

        $this->assertSame('Platform Admin', $admin->name);
        $this->assertSame(User::ROLE_ADMIN, $admin->role);
        $this->assertSame(User::STATUS_ACTIVE, $admin->status);
        $this->assertNotSame('Str0ng!Pass', $admin->password);
        $this->assertTrue(Hash::check('Str0ng!Pass', $admin->password));
        $this->assertDatabaseCount('users', 1);
    }

    public function test_password_confirmation_mismatch_is_rejected(): void
    {
        $this->artisan('idlemach:create-admin')
            ->expectsQuestion('Admin name', 'Platform Admin')
            ->expectsQuestion('Admin email', 'admin@example.com')
            ->expectsQuestion('Admin password', 'Str0ng!Pass')
            ->expectsQuestion('Confirm admin password', 'Different1!')
            ->expectsOutputToContain('The password confirmation does not match.')
            ->assertExitCode(Command::FAILURE);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_weak_password_is_rejected(): void
    {
        $this->artisan('idlemach:create-admin')
            ->expectsQuestion('Admin name', 'Platform Admin')
            ->expectsQuestion('Admin email', 'admin@example.com')
            ->expectsQuestion('Admin password', 'weak')
            ->expectsQuestion('Confirm admin password', 'weak')
            ->expectsOutputToContain('The Admin password is invalid.')
            ->assertExitCode(Command::FAILURE);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_invalid_email_is_rejected(): void
    {
        $this->artisan('idlemach:create-admin')
            ->expectsQuestion('Admin name', 'Platform Admin')
            ->expectsQuestion('Admin email', 'not-an-email')
            ->expectsOutputToContain('The supplied Admin details are invalid.')
            ->assertExitCode(Command::FAILURE);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_duplicate_email_is_rejected_without_overwriting_the_existing_user(): void
    {
        $existing = User::factory()->create([
            'name' => 'Existing Buyer',
            'email' => 'taken@example.com',
            'password' => 'Original1!',
        ]);

        $originalPasswordHash = $existing->password;

        $this->artisan('idlemach:create-admin')
            ->expectsQuestion('Admin name', 'Platform Admin')
            ->expectsQuestion('Admin email', 'taken@example.com')
            ->expectsOutputToContain('The supplied Admin details are invalid.')
            ->assertExitCode(Command::FAILURE);

        $this->assertDatabaseCount('users', 1);

        $existing->refresh();

        $this->assertSame('Existing Buyer', $existing->name);
        $this->assertSame('taken@example.com', $existing->email);
        $this->assertSame(User::ROLE_BUYER, $existing->role);
        $this->assertSame($originalPasswordHash, $existing->password);
    }

    public function test_existing_admin_prevents_another_admin_from_being_created(): void
    {
        User::factory()->admin()->create(['email' => 'admin@example.com']);

        $this->artisan('idlemach:create-admin')
            ->expectsOutputToContain('An Admin account already exists.')
            ->assertExitCode(Command::FAILURE);

        $this->assertDatabaseCount('users', 1);
        $this->assertSame(
            'admin@example.com',
            User::query()->where('role', User::ROLE_ADMIN)->value('email')
        );
    }

    public function test_public_admin_registration_remains_blocked(): void
    {
        User::factory()->admin()->create(['email' => 'admin@example.com']);

        $this->post(route('register.store'), [
            'full_name' => 'Public Admin Attempt',
            'email' => 'public.admin@example.com',
            'phone' => '9876543210',
            'password' => 'Str0ng!Pass',
            'confirm_password' => 'Str0ng!Pass',
            'role' => User::ROLE_ADMIN,
            'terms' => 'on',
        ])->assertSessionHasErrors('role');

        $this->assertDatabaseCount('users', 1);
        $this->assertTrue(User::query()->firstOrFail()->isAdmin());
    }
}
