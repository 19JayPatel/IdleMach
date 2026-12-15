<?php

namespace Tests\Feature\Machine;

use App\Models\Booking;
use App\Models\Company;
use App\Models\Machine;
use App\Models\MachineSpecification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class MachineSpecificationManagementTest extends TestCase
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
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'specification_name' => 'Spindle Speed',
            'specification_value' => '4000 RPM',
            'unit' => 'RPM',
        ], $overrides);
    }

    private function createSpec(Machine $machine, array $overrides = []): MachineSpecification
    {
        $spec = $machine->specifications()->make();
        $spec->forceFill(array_merge([
            'specification_name' => 'Motor Power',
            'specification_value' => '15 kW',
            'unit' => 'kW',
            'sort_order' => 1,
        ], $overrides));
        $spec->save();

        return $spec;
    }

    private function createBookingFor(Machine $machine, User $buyer): Booking
    {
        $booking = new Booking;
        $booking->forceFill([
            'booking_number' => 'BK-SPEC-'.$machine->id,
            'machine_id' => $machine->id,
            'buyer_id' => $buyer->id,
            'required_date' => now()->addDay()->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'required_hours' => 2,
            'work_description' => 'Spec test booking.',
            'material' => 'Steel',
            'quantity' => 1,
            'special_requirements' => null,
            'hourly_rate' => 100,
            'total_amount' => 200,
            'status' => 'pending',
        ])->save();

        return $booking;
    }

    public function test_owner_can_view_machine_specifications_and_empty_state(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create(['name' => 'Spec Machine']);

        $this->actingAs($owner)
            ->get(route('owner.machines.show', $machine))
            ->assertOk()
            ->assertSee('Machine specifications')
            ->assertSee('No specifications have been added yet');

        $this->createSpec($machine, ['specification_name' => 'Spindle Speed', 'specification_value' => '4000 RPM']);

        $this->actingAs($owner)
            ->get(route('owner.machines.show', $machine))
            ->assertOk()
            ->assertSee('Spindle Speed')
            ->assertSee('4000 RPM')
            ->assertDontSee('No specifications have been added yet');
    }

    public function test_owner_can_add_a_valid_specification(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)
            ->post(route('owner.machines.specifications.store', $machine), $this->validPayload())
            ->assertRedirect(route('owner.machines.show', $machine))
            ->assertSessionHas('machine_spec_status', 'Specification added successfully.')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('machine_specifications', [
            'machine_id' => $machine->id,
            'specification_name' => 'Spindle Speed',
            'specification_value' => '4000 RPM',
            'unit' => 'RPM',
        ]);

        $spec = MachineSpecification::where('machine_id', $machine->id)->sole();
        $this->assertSame(1, $spec->sort_order);
    }

    public function test_owner_can_add_multiple_specifications_and_they_persist_after_refresh(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)->post(route('owner.machines.specifications.store', $machine), $this->validPayload([
            'specification_name' => 'Spindle Speed',
            'specification_value' => '4000 RPM',
            'unit' => 'RPM',
        ]))->assertSessionHasNoErrors();

        $this->actingAs($owner)->post(route('owner.machines.specifications.store', $machine), $this->validPayload([
            'specification_name' => 'Motor Power',
            'specification_value' => '15 kW',
            'unit' => 'kW',
        ]))->assertSessionHasNoErrors();

        $this->actingAs($owner)->post(route('owner.machines.specifications.store', $machine), $this->validPayload([
            'specification_name' => 'Machine Accuracy',
            'specification_value' => 'Â±0.01 mm',
            'unit' => 'mm',
        ]))->assertSessionHasNoErrors();

        $this->assertSame(3, $machine->specifications()->count());

        $this->actingAs($owner)
            ->get(route('owner.machines.show', $machine))
            ->assertOk()
            ->assertSeeInOrder(['Spindle Speed', 'Motor Power', 'Machine Accuracy']);
    }

    public function test_owner_can_edit_a_specification(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $spec = $this->createSpec($machine, ['specification_name' => 'Spindle Speed', 'specification_value' => '4000 RPM']);

        $this->actingAs($owner)
            ->patch(route('owner.machines.specifications.update', [$machine, $spec]), $this->validPayload([
                'specification_name' => 'Spindle Speed',
                'specification_value' => '4500 RPM',
                'unit' => 'RPM',
            ]))
            ->assertRedirect(route('owner.machines.show', $machine))
            ->assertSessionHas('machine_spec_status', 'Specification updated successfully.')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('machine_specifications', [
            'id' => $spec->id,
            'specification_name' => 'Spindle Speed',
            'specification_value' => '4500 RPM',
        ]);
    }

    public function test_owner_can_delete_a_specification_and_others_remain(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $spec1 = $this->createSpec($machine, ['specification_name' => 'Spindle Speed', 'sort_order' => 1]);
        $spec2 = $this->createSpec($machine, ['specification_name' => 'Motor Power', 'sort_order' => 2]);

        $this->actingAs($owner)
            ->delete(route('owner.machines.specifications.destroy', [$machine, $spec1]))
            ->assertRedirect(route('owner.machines.show', $machine))
            ->assertSessionHas('machine_spec_status', 'Specification deleted successfully.');

        $this->assertDatabaseMissing('machine_specifications', ['id' => $spec1->id]);
        $this->assertDatabaseHas('machine_specifications', ['id' => $spec2->id]);
        $this->assertSame(1, $machine->specifications()->count());
    }

    public function test_machine_creation_without_specifications_continues_working(): void
    {
        [$owner] = $this->ownerWithCompany();

        $this->actingAs($owner)
            ->post(route('owner.machines.store'), [
                'name' => 'No Spec Machine',
                'machine_type' => 'CNC Turning',
                'brand' => 'Haas',
                'model' => 'ST-20',
                'description' => 'No specs.',
                'address' => '12 Industrial Estate',
                'city' => 'Rajkot',
                'state' => 'Gujarat',
                'pincode' => '360004',
                'hourly_rate' => '850.50',
            ])
            ->assertRedirect(route('owner.machines'))
            ->assertSessionHasNoErrors();

        $machine = Machine::where('name', 'No Spec Machine')->sole();
        $this->assertSame(0, $machine->specifications()->count());
    }

    public function test_validation_rejects_missing_empty_and_invalid_specification_fields(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)
            ->from(route('owner.machines.show', $machine))
            ->post(route('owner.machines.specifications.store', $machine), [
                'specification_name' => '',
                'specification_value' => '',
            ])
            ->assertRedirect(route('owner.machines.show', $machine))
            ->assertSessionHasErrors(['specification_name', 'specification_value'], null, 'specificationCreate');

        $this->actingAs($owner)
            ->from(route('owner.machines.show', $machine))
            ->post(route('owner.machines.specifications.store', $machine), [
                'specification_name' => '   ',
                'specification_value' => '   ',
            ])
            ->assertRedirect(route('owner.machines.show', $machine))
            ->assertSessionHasErrors(['specification_name', 'specification_value'], null, 'specificationCreate');

        $this->actingAs($owner)
            ->from(route('owner.machines.show', $machine))
            ->post(route('owner.machines.specifications.store', $machine), [
                'specification_name' => str_repeat('A', 256),
                'specification_value' => str_repeat('B', 256),
                'unit' => str_repeat('C', 256),
            ])
            ->assertRedirect(route('owner.machines.show', $machine))
            ->assertSessionHasErrors(['specification_name', 'specification_value', 'unit'], null, 'specificationCreate');

        $this->assertSame(0, $machine->specifications()->count());
    }

    public function test_array_shaped_specification_input_returns_validation_error_not_500(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $response = $this->actingAs($owner)
            ->from(route('owner.machines.show', $machine))
            ->post(route('owner.machines.specifications.store', $machine), [
                'specification_name' => ['bad'],
                'specification_value' => ['bad'],
                'unit' => ['bad'],
            ]);

        $response->assertRedirect(route('owner.machines.show', $machine));
        $response->assertSessionHasErrors(['specification_name', 'specification_value', 'unit'], null, 'specificationCreate');
        $this->assertSame(0, $machine->specifications()->count());
    }

    public function test_valid_technical_units_and_symbols_are_accepted(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)
            ->post(route('owner.machines.specifications.store', $machine), $this->validPayload([
                'specification_name' => 'Accuracy / Tolerance',
                'specification_value' => 'Â±0.01 mm @ 100% load',
                'unit' => 'mm',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('machine_specifications', [
            'machine_id' => $machine->id,
            'specification_name' => 'Accuracy / Tolerance',
            'specification_value' => 'Â±0.01 mm @ 100% load',
        ]);
    }

    public function test_duplicate_specification_names_are_rejected_case_insensitively_within_same_machine(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $this->createSpec($machine, ['specification_name' => 'Spindle Speed']);

        $this->actingAs($owner)
            ->from(route('owner.machines.show', $machine))
            ->post(route('owner.machines.specifications.store', $machine), $this->validPayload([
                'specification_name' => 'spindle speed',
                'specification_value' => '5000 RPM',
            ]))
            ->assertRedirect(route('owner.machines.show', $machine))
            ->assertSessionHasErrors(['specification_name'], null, 'specificationCreate');

        $this->assertSame(1, $machine->specifications()->count());
    }

    public function test_same_specification_name_is_allowed_on_different_machines(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machineA = Machine::factory()->for($company)->create();
        $machineB = Machine::factory()->for($company)->create();
        $this->createSpec($machineA, ['specification_name' => 'Spindle Speed']);

        $this->actingAs($owner)
            ->post(route('owner.machines.specifications.store', $machineB), $this->validPayload([
                'specification_name' => 'Spindle Speed',
                'specification_value' => '3000 RPM',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('machine_specifications', [
            'machine_id' => $machineB->id,
            'specification_name' => 'Spindle Speed',
        ]);
    }

    public function test_existing_specification_can_keep_its_name_during_update(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $spec = $this->createSpec($machine, ['specification_name' => 'Spindle Speed', 'specification_value' => '4000 RPM']);

        $this->actingAs($owner)
            ->patch(route('owner.machines.specifications.update', [$machine, $spec]), $this->validPayload([
                'specification_name' => 'Spindle Speed',
                'specification_value' => '4500 RPM',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame('4500 RPM', $spec->fresh()->specification_value);
    }

    public function test_maximum_specification_count_is_enforced_and_update_still_allowed_at_limit(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        for ($i = 1; $i <= MachineSpecification::MAX_PER_MACHINE; $i++) {
            $this->createSpec($machine, [
                'specification_name' => 'Spec '.$i,
                'specification_value' => 'Value '.$i,
                'sort_order' => $i,
            ]);
        }

        $this->actingAs($owner)
            ->from(route('owner.machines.show', $machine))
            ->post(route('owner.machines.specifications.store', $machine), $this->validPayload([
                'specification_name' => 'Spec Overflow',
            ]))
            ->assertRedirect(route('owner.machines.show', $machine))
            ->assertSessionHasErrors(['specification_name'], null, 'specificationCreate');

        $this->assertSame(MachineSpecification::MAX_PER_MACHINE, $machine->specifications()->count());

        $existing = $machine->specifications()->first();
        $this->actingAs($owner)
            ->patch(route('owner.machines.specifications.update', [$machine, $existing]), $this->validPayload([
                'specification_name' => $existing->specification_name,
                'specification_value' => 'Updated Value',
            ]))
            ->assertSessionHasNoErrors();
    }

    public function test_guests_cannot_manage_specifications(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $spec = $this->createSpec($machine);

        $this->post(route('owner.machines.specifications.store', $machine), $this->validPayload())
            ->assertRedirect(route('login'));
        $this->patch(route('owner.machines.specifications.update', [$machine, $spec]), $this->validPayload())
            ->assertRedirect(route('login'));
        $this->delete(route('owner.machines.specifications.destroy', [$machine, $spec]))
            ->assertRedirect(route('login'));

        $this->assertDatabaseHas('machine_specifications', ['id' => $spec->id]);
    }

    public function test_buyers_and_admins_cannot_manage_specifications(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $spec = $this->createSpec($machine);

        foreach ([User::ROLE_BUYER, User::ROLE_ADMIN] as $role) {
            $this->actingAs($this->createUserWithRole($role));

            $this->post(route('owner.machines.specifications.store', $machine), $this->validPayload())
                ->assertForbidden();
            $this->patch(route('owner.machines.specifications.update', [$machine, $spec]), $this->validPayload())
                ->assertForbidden();
            $this->delete(route('owner.machines.specifications.destroy', [$machine, $spec]))
                ->assertForbidden();
        }

        $this->assertSame(1, $machine->specifications()->count());
    }

    public function test_blocked_owner_cannot_manage_specifications(): void
    {
        $owner = $this->createUserWithRole(User::ROLE_OWNER, User::STATUS_BLOCKED);
        $company = Company::factory()->for($owner)->create();
        $machine = Machine::factory()->for($company)->create();
        $spec = $this->createSpec($machine);

        $this->actingAs($owner)
            ->post(route('owner.machines.specifications.store', $machine), $this->validPayload())
            ->assertForbidden();
        $this->actingAs($owner)
            ->patch(route('owner.machines.specifications.update', [$machine, $spec]), $this->validPayload())
            ->assertForbidden();
        $this->actingAs($owner)
            ->delete(route('owner.machines.specifications.destroy', [$machine, $spec]))
            ->assertForbidden();

        $this->assertDatabaseHas('machine_specifications', ['id' => $spec->id]);
    }

    public function test_owner_cannot_manage_another_owners_specifications(): void
    {
        [$owner] = $this->ownerWithCompany();
        $otherOwner = $this->createUserWithRole(User::ROLE_OWNER);
        $otherCompany = Company::factory()->for($otherOwner)->create();
        $otherMachine = Machine::factory()->for($otherCompany)->create();
        $otherSpec = $this->createSpec($otherMachine, ['specification_name' => 'Protected Spec']);

        $this->actingAs($owner)
            ->post(route('owner.machines.specifications.store', $otherMachine), $this->validPayload())
            ->assertNotFound();
        $this->actingAs($owner)
            ->patch(route('owner.machines.specifications.update', [$otherMachine, $otherSpec]), $this->validPayload([
                'specification_name' => 'Hacked',
            ]))
            ->assertNotFound();
        $this->actingAs($owner)
            ->delete(route('owner.machines.specifications.destroy', [$otherMachine, $otherSpec]))
            ->assertNotFound();

        $this->assertDatabaseHas('machine_specifications', ['id' => $otherSpec->id, 'specification_name' => 'Protected Spec']);
    }

    public function test_specification_cannot_be_managed_through_incorrect_parent_machine(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machineA = Machine::factory()->for($company)->create();
        $machineB = Machine::factory()->for($company)->create();
        $specB = $this->createSpec($machineB, ['specification_name' => 'Machine B Spec']);

        // Valid payload: must still return 404 (no info leak / no mutation).
        $this->actingAs($owner)
            ->patch(route('owner.machines.specifications.update', [$machineA, $specB]), $this->validPayload(['specification_name' => 'Wrong Parent']))
            ->assertNotFound();

        // Invalid payload: must also return 404 before validation exposes spec details.
        $this->actingAs($owner)
            ->patch(route('owner.machines.specifications.update', [$machineA, $specB]), [
                'specification_name' => '',
                'specification_value' => '',
                'unit' => ['bad'],
            ])
            ->assertNotFound();

        $this->actingAs($owner)
            ->delete(route('owner.machines.specifications.destroy', [$machineA, $specB]))
            ->assertNotFound();

        $this->assertDatabaseHas('machine_specifications', [
            'id' => $specB->id,
            'machine_id' => $machineB->id,
            'specification_name' => 'Machine B Spec',
        ]);
    }

    public function test_case_insensitive_duplicate_name_is_rejected_on_update(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $this->createSpec($machine, ['specification_name' => 'Spindle Speed', 'sort_order' => 1]);
        $second = $this->createSpec($machine, ['specification_name' => 'Motor Power', 'sort_order' => 2]);

        $this->actingAs($owner)
            ->from(route('owner.machines.show', $machine))
            ->patch(route('owner.machines.specifications.update', [$machine, $second]), $this->validPayload([
                'specification_name' => ' spindle speed ',
                'specification_value' => '15 kW',
            ]))
            ->assertRedirect(route('owner.machines.show', $machine))
            ->assertSessionHasErrors(['specification_name'], null, 'specificationUpdate');

        $this->assertSame('Motor Power', $second->fresh()->specification_name);
    }

    public function test_validation_failure_reopens_only_the_failed_specification_form_with_its_old_input(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $first = $this->createSpec($machine, [
            'specification_name' => 'Spindle Speed',
            'specification_value' => '4000 RPM',
            'sort_order' => 1,
        ]);
        $second = $this->createSpec($machine, [
            'specification_name' => 'Motor Power',
            'specification_value' => '15 kW',
            'sort_order' => 2,
        ]);

        // Add failure: add form reopens with its own old input; edit forms stay closed.
        $this->actingAs($owner)
            ->from(route('owner.machines.show', $machine))
            ->post(route('owner.machines.specifications.store', $machine), $this->validPayload([
                'spec_form' => 'create',
                'specification_name' => 'spindle speed',
                'specification_value' => '9999 RPM',
            ]))
            ->assertRedirect(route('owner.machines.show', $machine));

        $html = $this->actingAs($owner)
            ->get(route('owner.machines.show', $machine))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('class="collapse show mt-3" id="add-specification-form"', $html);
        $this->assertStringContainsString('value="spindle speed"', $html);
        $this->assertStringContainsString('value="9999 RPM"', $html);
        $this->assertStringContainsString('class="collapse " id="edit-spec-'.$first->id.'"', $html);
        $this->assertStringContainsString('class="collapse " id="edit-spec-'.$second->id.'"', $html);

        // Update failure: only the submitted spec's edit form reopens; add form is closed.
        $this->actingAs($owner)
            ->from(route('owner.machines.show', $machine))
            ->patch(route('owner.machines.specifications.update', [$machine, $second]), [
                'specification_id' => $second->id,
                'specification_name' => 'Motor Power',
                'specification_value' => '',
                'unit' => 'kW',
            ])
            ->assertRedirect(route('owner.machines.show', $machine));

        $html = $this->actingAs($owner)
            ->get(route('owner.machines.show', $machine))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('class="collapse " id="edit-spec-'.$first->id.'"', $html);
        $this->assertStringContainsString('class="collapse show" id="edit-spec-'.$second->id.'"', $html);
        $this->assertStringContainsString('class="collapse  mt-3" id="add-specification-form"', $html);
        $this->assertStringContainsString('value="'.$first->specification_value.'"', $html);
        $this->assertStringContainsString('value="'.$second->specification_name.'"', $html);
    }

    public function test_client_supplied_machine_id_cannot_move_specification_and_protected_fields_not_changed(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $otherCompany = Company::factory()->create();
        $machine = Machine::factory()->for($company)->create([
            'approval_status' => Machine::APPROVAL_APPROVED,
            'operational_status' => Machine::OPERATION_ACTIVE,
            'machine_code' => 'MCH-SPEC-LOCK',
        ]);
        $spec = $this->createSpec($machine, ['specification_name' => 'Locked Spec']);

        $this->actingAs($owner)
            ->patch(route('owner.machines.specifications.update', [$machine, $spec]), $this->validPayload([
                'specification_name' => 'Locked Spec',
                'specification_value' => 'Updated',
                'machine_id' => 999999,
                'company_id' => $otherCompany->id,
                'approval_status' => Machine::APPROVAL_REJECTED,
                'operational_status' => Machine::OPERATION_INACTIVE,
                'machine_code' => 'HACKED',
            ]))
            ->assertSessionHasNoErrors();

        $fresh = $spec->fresh();
        $machineFresh = $machine->fresh();
        $this->assertSame($machine->id, $fresh->machine_id);
        $this->assertSame('Updated', $fresh->specification_value);
        $this->assertSame(Machine::APPROVAL_APPROVED, $machineFresh->approval_status);
        $this->assertSame(Machine::OPERATION_ACTIVE, $machineFresh->operational_status);
        $this->assertSame('MCH-SPEC-LOCK', $machineFresh->machine_code);
        $this->assertSame($company->id, $machineFresh->company_id);
    }

    public function test_specification_routes_have_auth_and_owner_role_middleware(): void
    {
        $routes = [
            'owner.machines.specifications.store',
            'owner.machines.specifications.update',
            'owner.machines.specifications.destroy',
        ];

        foreach ($routes as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, 'Missing route: '.$name);
            $this->assertContains('auth', $route->gatherMiddleware());
            $this->assertContains('role:'.User::ROLE_OWNER, $route->gatherMiddleware());
        }
    }

    public function test_specification_management_does_not_change_machine_status_and_existing_images_still_work(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create([
            'approval_status' => Machine::APPROVAL_APPROVED,
            'operational_status' => Machine::OPERATION_ACTIVE,
        ]);
        $spec = $this->createSpec($machine);

        $this->actingAs($owner)
            ->patch(route('owner.machines.specifications.update', [$machine, $spec]), $this->validPayload([
                'specification_name' => 'Motor Power',
                'specification_value' => '20 kW',
            ]))
            ->assertSessionHasNoErrors();

        $fresh = $machine->fresh();
        $this->assertSame(Machine::APPROVAL_APPROVED, $fresh->approval_status);
        $this->assertSame(Machine::OPERATION_ACTIVE, $fresh->operational_status);

        // Existing image routes remain registered/usable.
        $this->assertNotNull(Route::getRoutes()->getByName('owner.machines.images.store'));
        $this->assertNotNull(Route::getRoutes()->getByName('owner.machines.images.primary'));
        $this->assertNotNull(Route::getRoutes()->getByName('owner.machines.images.destroy'));
    }

    public function test_machine_deletion_removes_specifications_and_booked_machine_delete_preserves_specs(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $buyer = $this->createUserWithRole(User::ROLE_BUYER);
        $machine = Machine::factory()->for($company)->create();
        $spec = $this->createSpec($machine);

        $this->actingAs($owner)
            ->delete(route('owner.machines.destroy', $machine))
            ->assertRedirect(route('owner.machines'));

        $this->assertDatabaseMissing('machines', ['id' => $machine->id]);
        $this->assertDatabaseMissing('machine_specifications', ['id' => $spec->id]);

        [$owner2, $company2] = $this->ownerWithCompany();
        $blockedMachine = Machine::factory()->for($company2)->create();
        $blockedSpec = $this->createSpec($blockedMachine, ['specification_name' => 'Blocked Spec']);
        $this->createBookingFor($blockedMachine, $buyer);

        $this->actingAs($owner2)
            ->from(route('owner.machines.show', $blockedMachine))
            ->delete(route('owner.machines.destroy', $blockedMachine))
            ->assertRedirect(route('owner.machines.show', $blockedMachine))
            ->assertSessionHasErrors('machine_delete');

        $this->assertDatabaseHas('machines', ['id' => $blockedMachine->id]);
        $this->assertDatabaseHas('machine_specifications', ['id' => $blockedSpec->id]);
    }

    public function test_specification_text_is_escaped_on_machine_details_page(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $dangerous = '<script>alert("xss")</script>';
        $this->createSpec($machine, [
            'specification_name' => $dangerous,
            'specification_value' => $dangerous,
        ]);

        $this->actingAs($owner)
            ->get(route('owner.machines.show', $machine))
            ->assertOk()
            ->assertDontSee($dangerous, false)
            ->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
    }

    public function test_failed_validation_leaves_existing_specification_unchanged(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $spec = $this->createSpec($machine, ['specification_name' => 'Spindle Speed', 'specification_value' => '4000 RPM']);

        $this->actingAs($owner)
            ->from(route('owner.machines.show', $machine))
            ->patch(route('owner.machines.specifications.update', [$machine, $spec]), [
                'specification_name' => '',
                'specification_value' => '',
            ])
            ->assertRedirect(route('owner.machines.show', $machine))
            ->assertSessionHasErrors(['specification_name', 'specification_value'], null, 'specificationUpdate');

        $fresh = $spec->fresh();
        $this->assertSame('Spindle Speed', $fresh->specification_name);
        $this->assertSame('4000 RPM', $fresh->specification_value);
    }

    public function test_public_machine_pages_still_render(): void
    {
        $this->get(route('machines'))->assertOk();
        $this->get(route('machine-details'))->assertOk();
    }
}
