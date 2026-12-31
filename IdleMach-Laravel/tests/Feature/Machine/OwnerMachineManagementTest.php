<?php

namespace Tests\Feature\Machine;

use App\Models\Booking;
use App\Models\Company;
use App\Models\Machine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class OwnerMachineManagementTest extends TestCase
{
    use CreatesUsersWithRoles;
    use RefreshDatabase;

    /**
     * @return array{0: User, 1: Company}
     */
    private function ownerWithCompany(): array
    {
        $owner = $this->createUserWithRole(User::ROLE_OWNER);
        $company = Company::factory()->for($owner)->create();

        return [$owner, $company];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validMachinePayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Backend Test CNC',
            'machine_type' => 'CNC Turning',
            'brand' => 'Haas',
            'model' => 'ST-20',
            'description' => 'A database-backed CNC turning machine.',
            'address' => '12 Industrial Estate',
            'city' => 'Rajkot',
            'state' => 'Gujarat',
            'pincode' => '360004',
            'hourly_rate' => '850.50',
        ], $overrides);
    }

    private function createBookingFor(Machine $machine, User $buyer): Booking
    {
        $booking = new Booking;

        // These columns are server-controlled in the application; this is
        // intentionally direct test setup rather than a request payload.
        $booking->forceFill([
            'booking_number' => 'BK-OWNER-'.$machine->id,
            'machine_id' => $machine->id,
            'buyer_id' => $buyer->id,
            'required_date' => now()->addDay()->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '14:00:00',
            'required_hours' => 4,
            'work_description' => 'Protected booking used to test machine deletion.',
            'material' => 'Mild Steel',
            'quantity' => 10,
            'special_requirements' => null,
            'hourly_rate' => 850.50,
            'total_amount' => 3402,
            'status' => 'pending',
        ])->save();

        return $booking;
    }

    public function test_corrected_listing_becomes_public_only_after_review_and_activation(): void
    {
        [$owner] = $this->ownerWithCompany();
        $admin = User::factory()->admin()->create();
        $this->actingAs($owner)->post(route('owner.machines.store'), $this->validMachinePayload())->assertSessionHasNoErrors();
        $machine = Machine::sole();
        $public = route('machines.show', $machine);
        $reason = 'Please specify spindle speed';
        $this->actingAs($admin)->patch(route('admin.machines.reject', $machine), ['rejection_reason' => $reason])->assertSessionHasNoErrors();
        $this->assertSame(1, $owner->notifications()->count());
        $this->actingAs($owner)->get(route('owner.machines.show', $machine))->assertSee($reason);
        $this->patch(route('owner.machines.update', $machine), $this->validMachinePayload(['description' => 'Spindle speed 5000 RPM']))->assertSessionHasNoErrors();
        $this->patch(route('owner.machines.resubmit', $machine))->assertSessionHasNoErrors();
        $this->assertSame('pending', $machine->refresh()->approval_status);
        $this->get($public)->assertNotFound();
        $this->actingAs($admin)->patch(route('admin.machines.approve', $machine))->assertSessionHasNoErrors();
        $this->actingAs($owner)->patch(route('owner.machines.operational-status.update', $machine), ['operational_status' => 'active'])->assertSessionHasNoErrors();
        $this->assertSame($reason, $machine->refresh()->rejection_history[0]['rejection_reason']);
        auth()->logout();
        $this->get($public)->assertOk()->assertSee('Spindle speed 5000 RPM');
        $this->get('/machines')->assertOk()->assertSee($machine->name);
    }

    public function test_owner_sees_only_machines_owned_by_their_company(): void
    {
        [$owner, $company] = $this->ownerWithCompany();

        $ownMachine = Machine::factory()->for($company)->create([
            'name' => 'My Company CNC',
            'machine_code' => 'MCH-OWN0001',
        ]);

        $otherOwner = $this->createUserWithRole(User::ROLE_OWNER);
        $otherCompany = Company::factory()->for($otherOwner)->create();
        $otherMachine = Machine::factory()->for($otherCompany)->create([
            'name' => 'Another Company CNC',
            'machine_code' => 'MCH-OTHER01',
        ]);

        $this->actingAs($owner)
            ->get(route('owner.machines'))
            ->assertOk()
            ->assertSee('My Company CNC')
            ->assertSee('MCH-OWN0001')
            ->assertDontSee('Another Company CNC')
            ->assertDontSee('MCH-OTHER01');

        $this->assertNotSame($otherMachine->company_id, $ownMachine->company_id);
    }

    public function test_owner_machine_list_is_paginated_six_per_page_and_owner_scoped(): void
    {
        [$owner, $company] = $this->ownerWithCompany();

        foreach (range(1, 8) as $number) {
            $timestamp = now()->subMinutes(20 - $number);

            Machine::factory()->for($company)->create([
                'name' => sprintf('Owner Page Machine %02d', $number),
                'machine_code' => sprintf('MCH-PAGE%02d', $number),
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        }

        $otherOwner = $this->createUserWithRole(User::ROLE_OWNER);
        $otherCompany = Company::factory()->for($otherOwner)->create();
        Machine::factory()->for($otherCompany)->create([
            'name' => 'Foreign Page Machine',
            'machine_code' => 'MCH-FOREIGN',
        ]);

        $this->actingAs($owner)
            ->get(route('owner.machines'))
            ->assertOk()
            ->assertSee('Owner Page Machine 08')
            ->assertSee('Owner Page Machine 03')
            ->assertDontSee('Owner Page Machine 02')
            ->assertDontSee('Owner Page Machine 01')
            ->assertDontSee('Foreign Page Machine')
            ->assertSee('Showing 1–6 of 8 listings')
            ->assertSee('page=2', false);

        $this->get(route('owner.machines', ['page' => 2]))
            ->assertOk()
            ->assertSee('Owner Page Machine 02')
            ->assertSee('Owner Page Machine 01')
            ->assertDontSee('Owner Page Machine 08')
            ->assertDontSee('Foreign Page Machine')
            ->assertSee('Showing 7–8 of 8 listings');
    }

    public function test_owner_without_a_company_sees_an_empty_machine_list_and_cannot_create(): void
    {
        $owner = $this->createUserWithRole(User::ROLE_OWNER);

        $this->actingAs($owner)
            ->get(route('owner.machines'))
            ->assertOk()
            ->assertSee('No machines yet');

        $this->get(route('owner.add-machine'))->assertOk();

        $this->post(route('owner.machines.store'), $this->validMachinePayload())
            ->assertForbidden();

        $this->assertSame(0, Machine::count());
    }

    public function test_owner_can_create_a_pending_machine_without_accepting_protected_fields(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $admin = $this->createUserWithRole(User::ROLE_ADMIN);
        $otherCompany = Company::factory()->create();

        $this->actingAs($owner)
            ->post(route('owner.machines.store'), $this->validMachinePayload([
                'company_id' => $otherCompany->id,
                'owner_id' => $admin->id,
                'machine_code' => 'HACKED-CODE',
                'approval_status' => Machine::APPROVAL_APPROVED,
                'operational_status' => Machine::OPERATION_ACTIVE,
                'approved_by' => $admin->id,
                'approved_at' => now()->toDateTimeString(),
                'rejected_by' => $admin->id,
                'rejected_at' => now()->toDateTimeString(),
                'rejection_reason' => 'Injected rejection reason.',
            ]))
            ->assertRedirect(route('owner.machines'))
            ->assertSessionHas('machine_status', 'Machine submitted for approval.')
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Machine::count());

        $machine = Machine::where('name', 'Backend Test CNC')->firstOrFail();

        $this->assertSame($company->id, $machine->company_id);
        $this->assertNotSame('HACKED-CODE', $machine->machine_code);
        $this->assertStringStartsWith('MCH-', $machine->machine_code);
        $this->assertSame(Machine::APPROVAL_PENDING, $machine->approval_status);
        $this->assertSame(Machine::OPERATION_INACTIVE, $machine->operational_status);
        $this->assertNull($machine->approved_by);
        $this->assertNull($machine->approved_at);
        $this->assertNull($machine->rejected_by);
        $this->assertNull($machine->rejected_at);
        $this->assertNull($machine->rejection_reason);
        $this->assertSame('850.50', $machine->hourly_rate);
    }

    public function test_owner_can_create_using_the_existing_machine_name_input_alias(): void
    {
        [$owner] = $this->ownerWithCompany();

        $payload = $this->validMachinePayload();
        $payload['machine_name'] = $payload['name'];
        unset($payload['name']);

        $this->actingAs($owner)
            ->post(route('owner.machines.store'), $payload)
            ->assertRedirect(route('owner.machines'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('machines', ['name' => 'Backend Test CNC']);
    }

    public function test_machine_creation_validates_the_real_database_columns(): void
    {
        [$owner] = $this->ownerWithCompany();

        $this->actingAs($owner)
            ->post(route('owner.machines.store'), $this->validMachinePayload([
                'name' => '',
                'machine_type' => '',
                'description' => '',
                'hourly_rate' => 'not-a-number',
                'pincode' => '12345678901',
            ]))
            ->assertSessionHasErrors([
                'name' => 'Enter the machine name.',
                'machine_type' => 'Select the machine category.',
                'description' => 'Enter a machine description.',
                'hourly_rate' => 'Enter a valid hourly rate.',
                'pincode',
            ]);

        $this->assertSame(0, Machine::count());
    }

    public function test_owner_can_view_saved_details_for_their_machine(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create([
            'name' => 'Details Machine',
            'machine_code' => 'MCH-DETAIL01',
            'description' => 'Saved description for the details page.',
            'city' => 'Ahmedabad',
            'hourly_rate' => 975,
        ]);

        $this->actingAs($owner)
            ->get(route('owner.machines.show', $machine))
            ->assertOk()
            ->assertSee('Details Machine')
            ->assertSee('MCH-DETAIL01')
            ->assertSee('Saved description for the details page.')
            ->assertSee('Ahmedabad')
            ->assertSee('975.00');
    }

    public function test_owner_can_open_edit_form_and_update_only_editable_fields(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $otherCompany = Company::factory()->create();
        $admin = $this->createUserWithRole(User::ROLE_ADMIN);
        $approvedAt = now()->subDay();

        $machine = Machine::factory()->for($company)->create([
            'name' => 'Original Machine',
            'machine_code' => 'MCH-ORIGINAL',
            'machine_type' => 'CNC Turning',
            'city' => 'Rajkot',
            'approval_status' => Machine::APPROVAL_APPROVED,
            'operational_status' => Machine::OPERATION_ACTIVE,
            'approved_by' => $admin->id,
            'approved_at' => $approvedAt,
        ]);

        $this->actingAs($owner)
            ->get(route('owner.machines.edit', $machine))
            ->assertOk()
            ->assertSee('Original Machine')
            ->assertSee('MCH-ORIGINAL')
            ->assertSee(route('owner.machines.update', $machine), false);

        $this->patch(route('owner.machines.update', $machine), $this->validMachinePayload([
            'name' => 'Updated Machine',
            'machine_type' => 'CNC Milling',
            'description' => 'Updated description from the owner form.',
            'city' => 'Surat',
            'hourly_rate' => '999.99',
            'company_id' => $otherCompany->id,
            'owner_id' => $admin->id,
            'machine_code' => 'HACKED-EDIT',
            'approval_status' => Machine::APPROVAL_REJECTED,
            'operational_status' => Machine::OPERATION_INACTIVE,
            'approved_by' => $admin->id,
            'approved_at' => now()->toDateTimeString(),
            'rejected_by' => $admin->id,
            'rejected_at' => now()->toDateTimeString(),
            'rejection_reason' => 'Injected rejection reason.',
        ]))
            ->assertRedirect(route('owner.machines.show', $machine))
            ->assertSessionHas('machine_status', 'Machine details updated successfully.')
            ->assertSessionHasNoErrors();

        $fresh = $machine->fresh();

        $this->assertSame('Updated Machine', $fresh->name);
        $this->assertSame('CNC Milling', $fresh->machine_type);
        $this->assertSame('Updated description from the owner form.', $fresh->description);
        $this->assertSame('Surat', $fresh->city);
        $this->assertSame('999.99', $fresh->hourly_rate);
        $this->assertSame($company->id, $fresh->company_id);
        $this->assertSame('MCH-ORIGINAL', $fresh->machine_code);
        $this->assertSame(Machine::APPROVAL_APPROVED, $fresh->approval_status);
        $this->assertSame(Machine::OPERATION_ACTIVE, $fresh->operational_status);
        $this->assertSame($admin->id, $fresh->approved_by);
        $this->assertSame(
            $approvedAt->toDateTimeString(),
            $fresh->approved_at->toDateTimeString()
        );
        $this->assertNull($fresh->rejected_by);
        $this->assertNull($fresh->rejected_at);
        $this->assertNull($fresh->rejection_reason);
    }

    public function test_invalid_machine_update_returns_to_the_edit_form_without_saving(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create(['name' => 'Stable Machine']);

        $this->actingAs($owner)
            ->from(route('owner.machines.edit', $machine))
            ->patch(route('owner.machines.update', $machine), $this->validMachinePayload([
                'name' => '',
            ]))
            ->assertRedirect(route('owner.machines.edit', $machine))
            ->assertSessionHasErrors('name');

        $this->assertSame('Stable Machine', $machine->fresh()->name);
    }

    public function test_owner_cannot_view_edit_update_or_delete_another_owners_machine(): void
    {
        [$owner] = $this->ownerWithCompany();
        $otherOwner = $this->createUserWithRole(User::ROLE_OWNER);
        $otherCompany = Company::factory()->for($otherOwner)->create();
        $otherMachine = Machine::factory()->for($otherCompany)->create([
            'name' => 'Protected Machine',
        ]);

        $this->actingAs($owner)
            ->get(route('owner.machines.show', $otherMachine))
            ->assertNotFound();

        $this->get(route('owner.machines.edit', $otherMachine))->assertNotFound();

        $this->patch(route('owner.machines.update', $otherMachine), $this->validMachinePayload([
            'name' => 'Stolen Machine',
        ]))->assertNotFound();

        $this->delete(route('owner.machines.destroy', $otherMachine))->assertNotFound();

        $this->assertSame('Protected Machine', $otherMachine->fresh()->name);
        $this->assertDatabaseHas('machines', ['id' => $otherMachine->id]);
    }

    public function test_owner_can_delete_an_eligible_machine(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create([
            'name' => 'Deletable Machine',
        ]);

        $this->actingAs($owner)
            ->delete(route('owner.machines.destroy', $machine))
            ->assertRedirect(route('owner.machines'))
            ->assertSessionHas('machine_status', 'Machine deleted successfully.');

        $this->assertDatabaseMissing('machines', ['id' => $machine->id]);
    }

    public function test_machine_with_bookings_cannot_be_deleted(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $buyer = $this->createUserWithRole(User::ROLE_BUYER);
        $machine = Machine::factory()->for($company)->create([
            'name' => 'Booked Machine',
        ]);
        $this->createBookingFor($machine, $buyer);

        $this->actingAs($owner)
            ->from(route('owner.machines'))
            ->delete(route('owner.machines.destroy', $machine))
            ->assertRedirect(route('owner.machines'))
            ->assertSessionHasErrors('machine_delete');

        $this->assertDatabaseHas('machines', ['id' => $machine->id]);
        $this->assertDatabaseHas('bookings', ['machine_id' => $machine->id]);
    }

    public function test_guests_cannot_use_machine_management_routes(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $this->get(route('owner.machines'))->assertRedirect(route('login'));
        $this->get(route('owner.add-machine'))->assertRedirect(route('login'));
        $this->get(route('owner.machines.show', $machine))->assertRedirect(route('login'));
        $this->get(route('owner.machines.edit', $machine))->assertRedirect(route('login'));
        $this->post(route('owner.machines.store'), $this->validMachinePayload())
            ->assertRedirect(route('login'));
        $this->patch(route('owner.machines.update', $machine), $this->validMachinePayload())
            ->assertRedirect(route('login'));
        $this->delete(route('owner.machines.destroy', $machine))
            ->assertRedirect(route('login'));

        $this->assertDatabaseHas('machines', ['id' => $machine->id]);
    }

    public function test_buyers_and_admins_cannot_use_owner_machine_management(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        foreach ([User::ROLE_BUYER, User::ROLE_ADMIN] as $role) {
            $this->actingAs($this->createUserWithRole($role));

            $this->get(route('owner.machines'))->assertForbidden();
            $this->get(route('owner.machines.show', $machine))->assertForbidden();
            $this->get(route('owner.machines.edit', $machine))->assertForbidden();
            $this->post(route('owner.machines.store'), $this->validMachinePayload())->assertForbidden();
            $this->patch(route('owner.machines.update', $machine), $this->validMachinePayload())->assertForbidden();
            $this->delete(route('owner.machines.destroy', $machine))->assertForbidden();
        }

        $this->assertDatabaseHas('machines', ['id' => $machine->id]);
    }

    public function test_new_machine_routes_keep_owner_authentication_and_role_middleware(): void
    {
        $routeNames = [
            'owner.machines.create',
            'owner.machines.store',
            'owner.machines.show',
            'owner.machines.edit',
            'owner.machines.update',
            'owner.machines.destroy',
        ];

        foreach ($routeNames as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);
            $this->assertNotNull($route, 'Missing route: '.$routeName);
            $this->assertContains('auth', $route->gatherMiddleware());
            $this->assertContains('role:'.User::ROLE_OWNER, $route->gatherMiddleware());
        }
    }

    public function test_machine_views_escape_owner_provided_text(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $dangerousName = '<script>alert("xss")</script>';
        $dangerousDescription = 'Description <img src=x onerror="alert(1)">';
        $machine = Machine::factory()->for($company)->create([
            'name' => $dangerousName,
            'description' => $dangerousDescription,
        ]);

        $this->actingAs($owner)
            ->get(route('owner.machines'))
            ->assertOk()
            ->assertDontSee($dangerousName, false)
            ->assertDontSee($dangerousDescription, false)
            ->assertSee('&lt;script&gt;', false);

        $this->get(route('owner.machines.show', $machine))
            ->assertOk()
            ->assertDontSee($dangerousName, false)
            ->assertDontSee($dangerousDescription, false)
            ->assertSee('&lt;script&gt;', false);
    }

    public function test_machine_details_page_shows_deletion_error_when_machine_has_bookings(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $buyer = $this->createUserWithRole(User::ROLE_BUYER);
        $machine = Machine::factory()->for($company)->create(['name' => 'Booked Machine']);
        Booking::query()->forceCreate([
            'booking_number' => 'BK-TEST-0001',
            'machine_id' => $machine->id,
            'buyer_id' => $buyer->id,
            'required_date' => '2026-12-20',
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
            'required_hours' => 1.00,
            'work_description' => 'Test booking',
            'hourly_rate' => 100.00,
            'total_amount' => 100.00,
            'status' => 'requested',
        ]);

        $response = $this->actingAs($owner)
            ->from(route('owner.machines.show', $machine))
            ->followingRedirects()
            ->delete(route('owner.machines.destroy', $machine));

        $response->assertOk();
        $response->assertSeeText('This machine cannot be deleted because it has booking records.');
        $this->assertDatabaseHas('machines', ['id' => $machine->id]);
        $this->assertDatabaseHas('bookings', ['id' => Booking::query()->first()->id]);
    }

    public function test_add_machine_modal_validation_errors_reopen_modal_and_keep_old_values(): void
    {
        [$owner] = $this->ownerWithCompany();

        $response = $this->actingAs($owner)
            ->from(route('owner.machines'))
            ->followingRedirects()
            ->post(route('owner.machines.store'), [
                'name' => '',
                'machine_type' => '',
                'city' => '',
                'state' => '',
                'pincode' => '',
                'hourly_rate' => '',
                'description' => '',
            ]);

        $response->assertOk();
        $response->assertSee('id="owner-add-auto-open"', false);
        $response->assertSee('id="owner-add-machine-validation-alert"', false);
        $response->assertSee('Please correct the highlighted fields in the Add machine form.', false);
        $response->assertSee('name="name"', false);
    }

    public function test_edit_modal_uses_safe_machine_type_selection_for_special_characters(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create([
            'machine_type' => "CNC [Quote']",
        ]);

        $this->actingAs($owner)
            ->get(route('owner.machines'))
            ->assertOk()
            ->assertSee('data-machine-type="CNC [Quote&#039;]"', false)
            ->assertDontSee("option[value='", false);
    }

    public function test_machine_with_child_records_but_no_bookings_can_be_deleted(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        DB::table('machine_images')->insert([
            'machine_id' => $machine->id,
            'image_path' => 'machines/test.png',
            'is_primary' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('machine_specifications')->insert([
            'machine_id' => $machine->id,
            'specification_name' => 'Capacity',
            'specification_value' => '10 ton',
            'unit' => 'ton',
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('machine_weekly_schedules')->insert([
            'machine_id' => $machine->id,
            'day_of_week' => 1,
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('machine_availability_exceptions')->insert([
            'machine_id' => $machine->id,
            'exception_date' => '2026-12-20',
            'exception_type' => 'closed',
            'start_time' => null,
            'end_time' => null,
            'reason' => 'Holiday',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('machine_reserved_periods')->insert([
            'machine_id' => $machine->id,
            'reserved_date' => '2026-12-20',
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
            'reason' => 'Manual hold',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner)
            ->delete(route('owner.machines.destroy', $machine))
            ->assertRedirect(route('owner.machines'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('machines', ['id' => $machine->id]);
        $this->assertDatabaseMissing('machine_images', ['machine_id' => $machine->id]);
        $this->assertDatabaseMissing('machine_specifications', ['machine_id' => $machine->id]);
        $this->assertDatabaseMissing('machine_weekly_schedules', ['machine_id' => $machine->id]);
        $this->assertDatabaseMissing('machine_availability_exceptions', ['machine_id' => $machine->id]);
        $this->assertDatabaseMissing('machine_reserved_periods', ['machine_id' => $machine->id]);
    }

    public function test_public_machine_pages_still_render(): void
    {
        $this->get(route('machines'))->assertOk();
        $this->get(route('machine-details'))->assertOk();
    }
}
