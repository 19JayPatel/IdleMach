<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function userWithRole(
        string $role,
        string $email,
        string $password = 'Current1!',
        array $attributes = [],
    ): User {
        $user = User::factory()->create(array_merge([
            'email' => $email,
            'password' => $password,
        ], $attributes));

        $user->forceFill([
            'role' => $role,
            'status' => User::STATUS_ACTIVE,
        ])->save();

        return $user;
    }

    /**
     * @return array<string, string>
     */
    private function roles(): array
    {
        return [
            User::ROLE_ADMIN => 'admin',
            User::ROLE_OWNER => 'owner',
            User::ROLE_BUYER => 'buyer',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function newPasswordPayload(string $currentPassword = 'Current1!'): array
    {
        return [
            'current_password' => $currentPassword,
            'new_password' => 'NewStr0ng!Pass',
            'confirm_password' => 'NewStr0ng!Pass',
        ];
    }

    public function test_admin_owner_and_buyer_can_each_change_their_password(): void
    {
        foreach ($this->roles() as $role => $prefix) {
            $user = $this->userWithRole($role, $prefix.'@example.com');

            $this->actingAs($user)
                ->patch(route($prefix.'.password.update'), $this->newPasswordPayload())
                ->assertRedirect(route($prefix.'.profile'))
                ->assertSessionHas('password_status', 'Password changed successfully.')
                ->assertSessionHasNoErrors();

            $fresh = $user->fresh();

            $this->assertTrue(Hash::check('NewStr0ng!Pass', $fresh->password));
            $this->assertFalse(Hash::check('Current1!', $fresh->password));
        }
    }

    public function test_incorrect_current_password_is_rejected(): void
    {
        $buyer = $this->userWithRole(User::ROLE_BUYER, 'buyer@example.com');
        $originalHash = $buyer->password;

        $this->actingAs($buyer)
            ->patch(route('buyer.password.update'), $this->newPasswordPayload('WrongPassword1!'))
            ->assertSessionHasErrors('current_password');

        $this->assertSame($originalHash, $buyer->fresh()->password);
    }

    public function test_missing_current_password_is_rejected(): void
    {
        $owner = $this->userWithRole(User::ROLE_OWNER, 'owner@example.com');
        $originalHash = $owner->password;

        $payload = $this->newPasswordPayload();
        unset($payload['current_password']);

        $this->actingAs($owner)
            ->patch(route('owner.password.update'), $payload)
            ->assertSessionHasErrors('current_password');

        $this->assertSame($originalHash, $owner->fresh()->password);
    }

    public function test_weak_new_password_is_rejected(): void
    {
        $admin = $this->userWithRole(User::ROLE_ADMIN, 'admin@example.com');
        $originalHash = $admin->password;

        $this->actingAs($admin)
            ->patch(route('admin.password.update'), [
                'current_password' => 'Current1!',
                'new_password' => 'weak',
                'confirm_password' => 'weak',
            ])
            ->assertSessionHasErrors('new_password');

        $this->assertSame($originalHash, $admin->fresh()->password);
    }

    public function test_password_confirmation_mismatch_is_rejected(): void
    {
        $buyer = $this->userWithRole(User::ROLE_BUYER, 'buyer@example.com');
        $originalHash = $buyer->password;

        $this->actingAs($buyer)
            ->patch(route('buyer.password.update'), [
                'current_password' => 'Current1!',
                'new_password' => 'NewStr0ng!Pass',
                'confirm_password' => 'Different1!',
            ])
            ->assertSessionHasErrors('new_password');

        $this->assertSame($originalHash, $buyer->fresh()->password);
    }

    public function test_successful_password_change_stores_a_hash(): void
    {
        $buyer = $this->userWithRole(User::ROLE_BUYER, 'buyer@example.com');

        $this->actingAs($buyer)
            ->patch(route('buyer.password.update'), $this->newPasswordPayload())
            ->assertRedirect(route('buyer.profile'));

        $stored = $buyer->fresh()->password;

        $this->assertNotSame('NewStr0ng!Pass', $stored);
        $this->assertTrue(Hash::check('NewStr0ng!Pass', $stored));
    }

    public function test_old_password_no_longer_authenticates(): void
    {
        $buyer = $this->userWithRole(User::ROLE_BUYER, 'buyer@example.com');

        $this->actingAs($buyer)
            ->patch(route('buyer.password.update'), $this->newPasswordPayload())
            ->assertRedirect(route('buyer.profile'));

        Auth::logout();
        $this->assertGuest();

        $this->post(route('login.store'), [
            'email' => 'buyer@example.com',
            'password' => 'Current1!',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_new_password_authenticates(): void
    {
        $owner = $this->userWithRole(User::ROLE_OWNER, 'owner@example.com');

        $this->actingAs($owner)
            ->patch(route('owner.password.update'), $this->newPasswordPayload())
            ->assertRedirect(route('owner.profile'));

        Auth::logout();
        $this->assertGuest();

        $this->post(route('login.store'), [
            'email' => 'owner@example.com',
            'password' => 'NewStr0ng!Pass',
        ])->assertRedirect(route('owner.dashboard'));

        $this->assertAuthenticatedAs($owner->fresh());
    }

    public function test_users_cannot_change_another_users_password(): void
    {
        $buyer = $this->userWithRole(User::ROLE_BUYER, 'buyer@example.com');
        $other = $this->userWithRole(User::ROLE_BUYER, 'other@example.com');
        $otherOriginalHash = $other->password;

        $this->actingAs($buyer)
            ->patch(route('buyer.password.update'), array_merge($this->newPasswordPayload(), [
                'id' => $other->id,
                'user_id' => $other->id,
                'email' => $other->email,
            ]))
            ->assertRedirect(route('buyer.profile'))
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('NewStr0ng!Pass', $buyer->fresh()->password));
        $this->assertSame($otherOriginalHash, $other->fresh()->password);
        $this->assertTrue(Hash::check('Current1!', $other->fresh()->password));
        $this->assertSame('other@example.com', $other->fresh()->email);
    }

    public function test_guests_cannot_access_the_endpoint(): void
    {
        foreach ($this->roles() as $prefix) {
            $this->patch(route($prefix.'.password.update'), $this->newPasswordPayload())
                ->assertRedirect(route('login'));
        }
    }

    public function test_role_and_status_cannot_be_modified_through_this_endpoint(): void
    {
        $admin = $this->userWithRole(User::ROLE_ADMIN, 'admin@example.com');

        $this->actingAs($admin)
            ->patch(route('admin.password.update'), array_merge($this->newPasswordPayload(), [
                'name' => 'Changed Name',
                'email' => 'changed@example.com',
                'role' => User::ROLE_BUYER,
                'status' => User::STATUS_BLOCKED,
            ]))
            ->assertRedirect(route('admin.profile'))
            ->assertSessionHasNoErrors();

        $fresh = $admin->fresh();

        $this->assertSame(User::ROLE_ADMIN, $fresh->role);
        $this->assertSame(User::STATUS_ACTIVE, $fresh->status);
        $this->assertSame('admin@example.com', $fresh->email);
        $this->assertTrue(Hash::check('NewStr0ng!Pass', $fresh->password));
    }

    public function test_repeated_incorrect_current_password_attempts_are_throttled(): void
    {
        $user = $this->userWithRole(User::ROLE_BUYER, 'buyer@example.com');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->actingAs($user)
                ->from(route('buyer.profile'))
                ->patch(route('buyer.password.update'), [
                    'current_password' => 'WrongPass1!',
                    'new_password' => 'NewStr0ng!Pass',
                    'confirm_password' => 'NewStr0ng!Pass',
                ])
                ->assertRedirect(route('buyer.profile'))
                ->assertSessionHasErrors(['current_password']);
        }

        $response = $this->actingAs($user)
            ->from(route('buyer.profile'))
            ->patch(route('buyer.password.update'), [
                'current_password' => 'WrongPass1!',
                'new_password' => 'NewStr0ng!Pass',
                'confirm_password' => 'NewStr0ng!Pass',
            ]);

        $response->assertRedirect(route('buyer.profile'));
        $response->assertSessionHasErrors(['current_password']);
        $this->assertStringContainsString('Too many password attempts.', session('errors')->first('current_password'));
        $this->assertTrue(Hash::check('Current1!', $user->fresh()->password));
    }

    public function test_successful_password_change_clears_rate_limiter_and_regenerates_session(): void
    {
        $user = $this->userWithRole(User::ROLE_OWNER, 'owner@example.com');

        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->actingAs($user)
                ->patch(route('owner.password.update'), [
                    'current_password' => 'WrongPass1!',
                    'new_password' => 'NewStr0ng!Pass',
                    'confirm_password' => 'NewStr0ng!Pass',
                ])
                ->assertSessionHasErrors(['current_password']);
        }

        $sessionBefore = session()->getId();

        $this->actingAs($user)
            ->patch(route('owner.password.update'), $this->newPasswordPayload())
            ->assertRedirect(route('owner.profile'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('password_status', 'Password changed successfully.');

        $this->assertNotSame($sessionBefore, session()->getId());
        $this->assertTrue(Hash::check('NewStr0ng!Pass', $user->fresh()->password));

        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->actingAs($user)
                ->from(route('owner.profile'))
                ->patch(route('owner.password.update'), [
                    'current_password' => 'WrongAgain1!',
                    'new_password' => 'Another1!Pass',
                    'confirm_password' => 'Another1!Pass',
                ])
                ->assertRedirect(route('owner.profile'))
                ->assertSessionHasErrors(['current_password']);
        }

        $this->actingAs($user)
            ->from(route('owner.profile'))
            ->patch(route('owner.password.update'), [
                'current_password' => 'WrongAgain1!',
                'new_password' => 'Another1!Pass',
                'confirm_password' => 'Another1!Pass',
            ])
            ->assertRedirect(route('owner.profile'))
            ->assertSessionHasErrors(['current_password']);

        $this->assertStringNotContainsString('Too many password attempts.', session('errors')->first('current_password'));
    }
}
