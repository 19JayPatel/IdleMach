<?php

namespace Tests\Feature\Profile;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function userWithRole(
        string $role,
        string $email,
        string $password = 'password',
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

    public function test_admin_can_update_their_name(): void
    {
        $admin = $this->userWithRole(User::ROLE_ADMIN, 'admin@example.com');

        $this->actingAs($admin)
            ->patch(route('admin.profile.update'), [
                'name' => 'Updated Admin',
                'email' => 'admin@example.com',
            ])
            ->assertRedirect(route('admin.profile'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Profile updated successfully.');

        $this->assertSame('Updated Admin', $admin->fresh()->name);
    }

    public function test_owner_can_update_their_name(): void
    {
        $owner = $this->userWithRole(User::ROLE_OWNER, 'owner@example.com');

        $this->actingAs($owner)
            ->patch(route('owner.profile.update'), [
                'name' => 'Updated Owner',
                'email' => 'owner@example.com',
            ])
            ->assertRedirect(route('owner.profile'))
            ->assertSessionHasNoErrors();

        $this->assertSame('Updated Owner', $owner->fresh()->name);
    }

    public function test_buyer_can_update_their_name(): void
    {
        $buyer = $this->userWithRole(User::ROLE_BUYER, 'buyer@example.com');

        $this->actingAs($buyer)
            ->patch(route('buyer.profile.update'), [
                'name' => 'Updated Buyer',
                'email' => 'buyer@example.com',
            ])
            ->assertRedirect(route('buyer.profile'))
            ->assertSessionHasNoErrors();

        $this->assertSame('Updated Buyer', $buyer->fresh()->name);
    }

    public function test_all_three_roles_can_update_their_email_immediately(): void
    {
        foreach ($this->roles() as $role => $prefix) {
            $user = $this->userWithRole($role, $prefix.'@example.com');

            $this->actingAs($user)
                ->patch(route($prefix.'.profile.update'), [
                    'name' => ucfirst($prefix).' Name',
                    'email' => $prefix.'.updated@example.com',
                    'current_password' => 'password',
                ])
                ->assertRedirect(route($prefix.'.profile'))
                ->assertSessionHasNoErrors();

            $this->assertSame($prefix.'.updated@example.com', $user->fresh()->email);
        }
    }

    public function test_email_is_saved_in_lowercase(): void
    {
        $owner = $this->userWithRole(User::ROLE_OWNER, 'owner@example.com');

        $this->actingAs($owner)
            ->patch(route('owner.profile.update'), [
                'name' => 'Owner Name',
                'email' => 'OWNER.UPDATED@EXAMPLE.COM',
                'current_password' => 'password',
            ])
            ->assertRedirect(route('owner.profile'))
            ->assertSessionHasNoErrors();

        $this->assertSame('owner.updated@example.com', $owner->fresh()->email);
    }

    public function test_duplicate_email_is_rejected(): void
    {
        $owner = $this->userWithRole(User::ROLE_OWNER, 'owner@example.com');
        $this->userWithRole(User::ROLE_BUYER, 'taken@example.com');

        $this->actingAs($owner)
            ->from(route('owner.profile'))
            ->patch(route('owner.profile.update'), [
                'name' => 'Owner Name',
                'email' => 'taken@example.com',
            ])
            ->assertRedirect(route('owner.profile'))
            ->assertSessionHasErrors(['email']);

        $this->assertSame('owner@example.com', $owner->fresh()->email);
    }

    public function test_invalid_email_is_rejected(): void
    {
        $admin = $this->userWithRole(User::ROLE_ADMIN, 'admin@example.com');

        $this->actingAs($admin)
            ->from(route('admin.profile'))
            ->patch(route('admin.profile.update'), [
                'name' => 'Admin Name',
                'email' => 'not-an-email',
            ])
            ->assertRedirect(route('admin.profile'))
            ->assertSessionHasErrors(['email']);
    }

    public function test_changing_email_without_current_password_is_rejected(): void
    {
        $buyer = $this->userWithRole(User::ROLE_BUYER, 'buyer@example.com');

        $this->actingAs($buyer)
            ->from(route('buyer.profile'))
            ->patch(route('buyer.profile.update'), [
                'name' => 'Buyer Name',
                'email' => 'new-buyer@example.com',
            ])
            ->assertRedirect(route('buyer.profile'))
            ->assertSessionHasErrors(['current_password']);

        $this->assertSame('buyer@example.com', $buyer->fresh()->email);
    }

    public function test_changing_email_with_incorrect_current_password_is_rejected(): void
    {
        $buyer = $this->userWithRole(User::ROLE_BUYER, 'buyer@example.com');

        $this->actingAs($buyer)
            ->from(route('buyer.profile'))
            ->patch(route('buyer.profile.update'), [
                'name' => 'Buyer Name',
                'email' => 'new-buyer@example.com',
                'current_password' => 'wrong-password',
            ])
            ->assertRedirect(route('buyer.profile'))
            ->assertSessionHasErrors(['current_password']);

        $this->assertSame('buyer@example.com', $buyer->fresh()->email);
    }

    public function test_changing_email_with_correct_current_password_succeeds(): void
    {
        $buyer = $this->userWithRole(User::ROLE_BUYER, 'buyer@example.com');

        $this->actingAs($buyer)
            ->patch(route('buyer.profile.update'), [
                'name' => 'Buyer Name',
                'email' => 'new-buyer@example.com',
                'current_password' => 'password',
            ])
            ->assertRedirect(route('buyer.profile'))
            ->assertSessionHasNoErrors();

        $this->assertSame('new-buyer@example.com', $buyer->fresh()->email);
    }

    public function test_users_cannot_update_another_users_profile(): void
    {
        $owner = $this->userWithRole(User::ROLE_OWNER, 'owner@example.com');
        $buyer = $this->userWithRole(User::ROLE_BUYER, 'buyer@example.com');

        $this->actingAs($owner)
            ->patch(route('buyer.profile.update'), [
                'name' => 'Hijacked',
                'email' => 'hijacked@example.com',
            ])
            ->assertForbidden();

        $this->assertSame('buyer@example.com', $buyer->fresh()->email);
        $this->assertSame('owner@example.com', $owner->fresh()->email);
    }

    public function test_users_cannot_change_their_role_status_password_or_verification_state(): void
    {
        $originalVerifiedAt = now()->startOfMinute();
        $buyer = $this->userWithRole(User::ROLE_BUYER, 'buyer@example.com', 'password', [
            'email_verified_at' => $originalVerifiedAt,
        ]);
        $originalPassword = $buyer->password;

        $this->actingAs($buyer)
            ->patch(route('buyer.profile.update'), [
                'name' => 'Still A Buyer',
                'email' => 'buyer@example.com',
                'role' => User::ROLE_ADMIN,
                'status' => User::STATUS_BLOCKED,
                'password' => 'NewPassword!123',
                'email_verified_at' => null,
            ])
            ->assertRedirect(route('buyer.profile'))
            ->assertSessionHasNoErrors();

        $fresh = $buyer->fresh();

        $this->assertSame('Still A Buyer', $fresh->name);
        $this->assertSame(User::ROLE_BUYER, $fresh->role);
        $this->assertSame(User::STATUS_ACTIVE, $fresh->status);
        $this->assertSame($originalPassword, $fresh->password);
        $this->assertTrue($fresh->email_verified_at->equalTo($originalVerifiedAt));
    }

    public function test_unauthenticated_users_cannot_access_the_update_endpoint(): void
    {
        foreach ($this->roles() as $prefix) {
            $this->patch(route($prefix.'.profile.update'), [
                'name' => 'Guest Attempt',
                'email' => 'guest@example.com',
            ])->assertRedirect(route('login'));
        }
    }

    public function test_existing_role_based_access_restrictions_remain_intact(): void
    {
        foreach ($this->roles() as $role => $prefix) {
            $actor = $this->userWithRole($role, $prefix.'@example.com');
            $this->actingAs($actor);

            $this->get(route($prefix.'.profile'))->assertOk();

            foreach ($this->roles() as $otherRole => $otherPrefix) {
                if ($otherRole === $role) {
                    continue;
                }

                $this->get(route($otherPrefix.'.profile'))->assertForbidden();
                $this->patch(route($otherPrefix.'.profile.update'), [
                    'name' => 'Forbidden Attempt',
                    'email' => $otherPrefix.'@example.com',
                ])->assertForbidden();
            }
        }
    }

    public function test_array_shaped_email_returns_validation_error_without_500(): void
    {
        $user = $this->userWithRole(User::ROLE_OWNER, 'owner@example.com');

        $response = $this->actingAs($user)
            ->from(route('owner.profile'))
            ->patch(route('owner.profile.update'), [
                'name' => 'Owner Name',
                'email' => ['owner@example.com'],
            ]);

        $response->assertRedirect(route('owner.profile'));
        $response->assertSessionHasErrors(['email']);
        $this->assertSame('owner@example.com', $user->fresh()->email);
    }

    public function test_valid_profile_update_still_works_after_array_input_hardening(): void
    {
        $user = $this->userWithRole(User::ROLE_BUYER, 'buyer@example.com');

        $response = $this->actingAs($user)
            ->patch(route('buyer.profile.update'), [
                'name' => 'Buyer Updated',
                'email' => 'BUYER.UPDATED@Example.com',
                'current_password' => 'password',
            ]);

        $response->assertRedirect(route('buyer.profile'));
        $response->assertSessionHasNoErrors();
        $this->assertSame('Buyer Updated', $user->fresh()->name);
        $this->assertSame('buyer.updated@example.com', $user->fresh()->email);
    }
}
