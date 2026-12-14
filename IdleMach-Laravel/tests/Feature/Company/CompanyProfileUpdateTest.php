<?php

namespace Tests\Feature\Company;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class CompanyProfileUpdateTest extends TestCase
{
    use CreatesUsersWithRoles;
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{0: User, 1: Company}
     */
    private function ownerWithCompany(array $attributes = []): array
    {
        $owner = $this->createUserWithRole(User::ROLE_OWNER);
        $company = Company::factory()->for($owner)->create($attributes);

        return [$owner, $company];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, string>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'company_name' => 'Updated Engineering',
            'gst_number' => '24AAPCS7890Q1Z5',
            'phone' => '9876543210',
            'email' => 'office@updated.test',
            'address' => '12 Industrial Estate',
            'city' => 'Rajkot',
            'state' => 'Gujarat',
            'pincode' => '360004',
            'description' => 'Updated workshop description.',
        ], $overrides);
    }

    public function test_owner_can_update_their_own_company_profile(): void
    {
        [$owner, $company] = $this->ownerWithCompany();

        $this->actingAs($owner)
            ->patch(route('owner.company-profile.update'), $this->payload())
            ->assertRedirect(route('owner.company-profile'))
            ->assertSessionHas('company_status', 'Company profile updated successfully.')
            ->assertSessionHasNoErrors();

        $this->assertSame('Updated Engineering', $company->fresh()->company_name);
    }

    public function test_updated_information_persists_in_the_database(): void
    {
        [$owner, $company] = $this->ownerWithCompany();

        $this->actingAs($owner)
            ->patch(route('owner.company-profile.update'), $this->payload([
                'email' => 'Office@Updated.Test',
            ]))
            ->assertRedirect(route('owner.company-profile'))
            ->assertSessionHasNoErrors();

        $fresh = $company->fresh();

        $this->assertSame('Updated Engineering', $fresh->company_name);
        $this->assertSame('24AAPCS7890Q1Z5', $fresh->gst_number);
        $this->assertSame('9876543210', $fresh->phone);
        $this->assertSame('office@updated.test', $fresh->email);
        $this->assertSame('12 Industrial Estate', $fresh->address);
        $this->assertSame('Rajkot', $fresh->city);
        $this->assertSame('Gujarat', $fresh->state);
        $this->assertSame('360004', $fresh->pincode);
        $this->assertSame('Updated workshop description.', $fresh->description);

        $this->get(route('owner.company-profile'))
            ->assertOk()
            ->assertSee('Updated Engineering')
            ->assertSee('office@updated.test');
    }

    public function test_owner_cannot_update_another_owners_company(): void
    {
        [$owner, $company] = $this->ownerWithCompany(['company_name' => 'My Company']);
        $otherOwner = $this->createUserWithRole(User::ROLE_OWNER);
        $otherCompany = Company::factory()->for($otherOwner)->create([
            'company_name' => 'Other Company',
        ]);

        $this->actingAs($owner)
            ->patch(route('owner.company-profile.update'), $this->payload([
                'id' => $otherCompany->id,
                'company_id' => $otherCompany->id,
                'company_name' => 'My Updated Company',
            ]))
            ->assertRedirect(route('owner.company-profile'))
            ->assertSessionHasNoErrors();

        $this->assertSame('My Updated Company', $company->fresh()->company_name);
        $this->assertSame('Other Company', $otherCompany->fresh()->company_name);
        $this->assertSame($otherOwner->id, $otherCompany->fresh()->user_id);
    }

    public function test_owner_cannot_change_company_user_id(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $otherOwner = $this->createUserWithRole(User::ROLE_OWNER);

        $this->actingAs($owner)
            ->patch(route('owner.company-profile.update'), $this->payload([
                'user_id' => $otherOwner->id,
                'owner_id' => $otherOwner->id,
            ]))
            ->assertRedirect(route('owner.company-profile'))
            ->assertSessionHasNoErrors();

        $this->assertSame($owner->id, $company->fresh()->user_id);
    }

    public function test_buyer_cannot_access_the_update_endpoint(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $buyer = $this->createUserWithRole(User::ROLE_BUYER);
        $originalName = $company->company_name;

        $this->actingAs($buyer)
            ->patch(route('owner.company-profile.update'), $this->payload())
            ->assertForbidden();

        $this->actingAs($buyer)
            ->get(route('owner.company-profile'))
            ->assertForbidden();

        $this->assertSame($originalName, $company->fresh()->company_name);
    }

    public function test_admin_cannot_update_company_information_through_this_endpoint(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $admin = $this->createUserWithRole(User::ROLE_ADMIN);
        $originalName = $company->company_name;

        $this->assertTrue($admin->can('view', $company));
        $this->assertFalse($admin->can('update', $company));

        $this->actingAs($admin)
            ->patch(route('owner.company-profile.update'), $this->payload())
            ->assertForbidden();

        $this->assertSame($originalName, $company->fresh()->company_name);
    }

    public function test_unauthenticated_users_cannot_access_the_update_endpoint(): void
    {
        $this->patch(route('owner.company-profile.update'), $this->payload())
            ->assertRedirect(route('login'));
    }
    public function test_array_shaped_company_name_returns_validation_error_without_500(): void
    {
        [$owner, $company] = $this->ownerWithCompany([
            'company_name' => 'Original Name',
        ]);

        $response = $this->actingAs($owner)
            ->from(route('owner.company-profile'))
            ->patch(route('owner.company-profile.update'), $this->payload([
                'company_name' => ['Updated Engineering'],
            ]));

        $response->assertRedirect(route('owner.company-profile'));
        $response->assertSessionHasErrors(['company_name']);
        $this->assertSame('Original Name', $company->fresh()->company_name);
    }

    public function test_invalid_company_data_is_rejected(): void
    {
        [$owner, $company] = $this->ownerWithCompany();

        $this->actingAs($owner)
            ->patch(route('owner.company-profile.update'), $this->payload([
                'email' => 'not-an-email',
                'pincode' => '12345678901',
            ]))
            ->assertSessionHasErrors(['email', 'pincode']);

        $fresh = $company->fresh();

        $this->assertSame($company->email, $fresh->email);
        $this->assertSame($company->pincode, $fresh->pincode);
    }

    public function test_duplicate_gst_number_is_rejected(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $otherOwner = $this->createUserWithRole(User::ROLE_OWNER);
        $otherCompany = Company::factory()->for($otherOwner)->create([
            'gst_number' => 'GSTDUPLICATE1',
        ]);

        $this->actingAs($owner)
            ->patch(route('owner.company-profile.update'), $this->payload([
                'gst_number' => 'GSTDUPLICATE1',
            ]))
            ->assertSessionHasErrors('gst_number');

        $this->assertNull($company->fresh()->gst_number);
        $this->assertSame('GSTDUPLICATE1', $otherCompany->fresh()->gst_number);
    }

    public function test_existing_gst_number_can_remain_unchanged(): void
    {
        [$owner, $company] = $this->ownerWithCompany([
            'gst_number' => 'GSTKEEP0001',
        ]);

        $this->actingAs($owner)
            ->patch(route('owner.company-profile.update'), $this->payload([
                'gst_number' => 'GSTKEEP0001',
                'company_name' => 'Kept GST Co',
            ]))
            ->assertRedirect(route('owner.company-profile'))
            ->assertSessionHasNoErrors();

        $fresh = $company->fresh();

        $this->assertSame('GSTKEEP0001', $fresh->gst_number);
        $this->assertSame('Kept GST Co', $fresh->company_name);
    }

    public function test_missing_required_fields_are_rejected(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $payload = $this->payload();
        unset($payload['company_name'], $payload['phone']);

        $this->actingAs($owner)
            ->patch(route('owner.company-profile.update'), $payload)
            ->assertSessionHasErrors(['company_name', 'phone']);

        $fresh = $company->fresh();

        $this->assertSame($company->company_name, $fresh->company_name);
        $this->assertSame($company->phone, $fresh->phone);
    }

    public function test_existing_company_ownership_relationships_remain_intact(): void
    {
        [$owner, $company] = $this->ownerWithCompany();

        $this->actingAs($owner)
            ->patch(route('owner.company-profile.update'), $this->payload())
            ->assertRedirect(route('owner.company-profile'))
            ->assertSessionHasNoErrors();

        $fresh = $company->fresh();

        $this->assertSame($owner->id, $fresh->user_id);
        $this->assertTrue($owner->company()->first()->is($fresh));
        $this->assertTrue($fresh->user()->first()->is($owner));
        $this->assertSame(1, Company::where('user_id', $owner->id)->count());
    }

    public function test_existing_role_profile_pages_still_render(): void
    {
        foreach ([
            User::ROLE_ADMIN => 'admin.profile',
            User::ROLE_OWNER => 'owner.profile',
            User::ROLE_BUYER => 'buyer.profile',
        ] as $role => $routeName) {
            $this->actingAs($this->createUserWithRole($role))
                ->get(route($routeName))
                ->assertOk();
        }

        [$owner] = $this->ownerWithCompany();

        $this->actingAs($owner)
            ->get(route('owner.company-profile'))
            ->assertOk();
    }
}
