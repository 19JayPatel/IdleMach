<?php

namespace Tests\Feature\Machine;

use App\Models\Booking;
use App\Models\Company;
use App\Models\Machine;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class MachineOperationalStatusManagementTest extends TestCase
{
    use CreatesUsersWithRoles;
    use RefreshDatabase;

    /** @return array{0: User, 1: Company, 2: Machine} */
    private function ownerWithMachine(array $machineOverrides = []): array
    {
        $owner = $this->createUserWithRole(User::ROLE_OWNER);
        $company = Company::factory()->for($owner)->create();
        $machine = Machine::factory()->for($company)->create($machineOverrides);

        return [$owner, $company, $machine];
    }

    private function createBooking(Machine $machine, User $buyer): Booking
    {
        $booking = new Booking;
        $booking->forceFill([
            'booking_number' => 'BK-OP-'.$machine->id.'-'.random_int(1, 99999),
            'machine_id' => $machine->id,
            'buyer_id' => $buyer->id,
            'required_date' => now()->addDays(5)->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'required_hours' => 2,
            'work_description' => 'Existing booking',
            'hourly_rate' => 500,
            'total_amount' => 1000,
            'status' => 'accepted',
        ]);
        $booking->save();

        return $booking;
    }

    public function test_owner_can_activate_an_approved_machine_without_changing_approval_fields(): void
    {
        $approvedAt = now()->subDay()->toDateTimeString();
        [$owner, , $machine] = $this->ownerWithMachine([
            'approval_status' => Machine::APPROVAL_APPROVED,
            'approved_by' => $this->createUserWithRole(User::ROLE_ADMIN)->id,
            'approved_at' => $approvedAt,
            'operational_status' => Machine::OPERATION_INACTIVE,
        ]);

        $this->actingAs($owner)
            ->patch(route('owner.machines.operational-status.update', $machine), [
                'operational_status' => Machine::OPERATION_ACTIVE,
            ])
            ->assertRedirect(route('owner.machines.show', $machine))
            ->assertSessionHas('machine_status')
            ->assertSessionHasNoErrors();

        $fresh = $machine->fresh();
        $this->assertSame(Machine::OPERATION_ACTIVE, $fresh->operational_status);
        $this->assertSame(Machine::APPROVAL_APPROVED, $fresh->approval_status);
        $this->assertSame($machine->approved_by, $fresh->approved_by);
        $this->assertSame($machine->approved_at?->toDateTimeString(), $fresh->approved_at?->toDateTimeString());
    }

    public function test_owner_can_deactivate_an_active_machine_and_existing_bookings_remain(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine([
            'approval_status' => Machine::APPROVAL_APPROVED,
            'operational_status' => Machine::OPERATION_ACTIVE,
        ]);
        $buyer = $this->createUserWithRole(User::ROLE_BUYER);
        $booking = $this->createBooking($machine, $buyer);
        $payment = Payment::query()->forceCreate([
            'booking_id' => $booking->id,
            'payment_reference' => 'PAY-OP-TEST',
            'amount' => 1000,
            'payment_method' => 'demo',
            'status' => 'successful',
        ]);

        $this->actingAs($owner)
            ->patch(route('owner.machines.operational-status.update', $machine), [
                'operational_status' => Machine::OPERATION_INACTIVE,
            ])
            ->assertSessionHasNoErrors();

        $fresh = $machine->fresh();
        $this->assertSame(Machine::OPERATION_INACTIVE, $fresh->operational_status);
        $this->assertSame(Machine::APPROVAL_APPROVED, $fresh->approval_status);
        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'status' => 'accepted']);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'successful']);
    }

    public function test_owner_cannot_activate_unapproved_machine(): void
    {
        foreach ([Machine::APPROVAL_PENDING, Machine::APPROVAL_REJECTED] as $approvalStatus) {
            [$owner, , $machine] = $this->ownerWithMachine([
                'approval_status' => $approvalStatus,
                'operational_status' => Machine::OPERATION_INACTIVE,
            ]);

            $this->actingAs($owner)
                ->patch(route('owner.machines.operational-status.update', $machine), [
                    'operational_status' => Machine::OPERATION_ACTIVE,
                    'approval_status' => Machine::APPROVAL_APPROVED,
                    'approved_by' => 99999,
                    'approved_at' => now()->toDateTimeString(),
                ])
                ->assertSessionHasErrors('operational_status', null, 'operationalStatus');

            $fresh = $machine->fresh();
            $this->assertSame(Machine::OPERATION_INACTIVE, $fresh->operational_status);
            $this->assertSame($approvalStatus, $fresh->approval_status);
            $this->assertNull($fresh->approved_by);
        }
    }

    public function test_protected_approval_fields_are_ignored_when_changing_operational_status(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine([
            'approval_status' => Machine::APPROVAL_APPROVED,
            'operational_status' => Machine::OPERATION_ACTIVE,
            'approved_by' => null,
        ]);

        $this->actingAs($owner)
            ->patch(route('owner.machines.operational-status.update', $machine), [
                'operational_status' => Machine::OPERATION_INACTIVE,
                'approval_status' => Machine::APPROVAL_PENDING,
                'approved_by' => 99999,
                'approved_at' => now()->toDateTimeString(),
                'rejected_by' => 99999,
            ])
            ->assertSessionHasNoErrors();

        $fresh = $machine->fresh();
        $this->assertSame(Machine::OPERATION_INACTIVE, $fresh->operational_status);
        $this->assertSame(Machine::APPROVAL_APPROVED, $fresh->approval_status);
        $this->assertNull($fresh->approved_by);
        $this->assertNull($fresh->rejected_by);
    }

    public function test_invalid_and_missing_status_values_are_rejected(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine([
            'approval_status' => Machine::APPROVAL_APPROVED,
        ]);

        foreach (['approved', 'pending', '', 'ACTIVE', 'unknown'] as $status) {
            $this->actingAs($owner)
                ->patch(route('owner.machines.operational-status.update', $machine), [
                    'operational_status' => $status,
                ])
                ->assertSessionHasErrors('operational_status', null, 'operationalStatus');
        }

        $this->actingAs($owner)
            ->patch(route('owner.machines.operational-status.update', $machine), [])
            ->assertSessionHasErrors('operational_status', null, 'operationalStatus');

        $this->actingAs($owner)
            ->patch(route('owner.machines.operational-status.update', $machine), [
                'operational_status' => ['active'],
            ])
            ->assertSessionHasErrorsIn('operationalStatus');

        $this->assertSame(Machine::OPERATION_INACTIVE, $machine->fresh()->operational_status);
    }

    public function test_repeated_same_status_is_a_safe_no_op(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine([
            'approval_status' => Machine::APPROVAL_APPROVED,
            'operational_status' => Machine::OPERATION_ACTIVE,
        ]);
        $before = $machine->updated_at;

        $this->actingAs($owner)
            ->patch(route('owner.machines.operational-status.update', $machine), [
                'operational_status' => Machine::OPERATION_ACTIVE,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(Machine::OPERATION_ACTIVE, $machine->fresh()->operational_status);
        $this->assertTrue($machine->fresh()->updated_at->equalTo($before));
    }

    public function test_machine_details_and_listing_ui_only_expose_allowed_status_actions(): void
    {
        [$owner, $company, $approved] = $this->ownerWithMachine([
            'name' => 'Approved Inactive Machine',
            'approval_status' => Machine::APPROVAL_APPROVED,
            'operational_status' => Machine::OPERATION_INACTIVE,
        ]);
        $pending = Machine::factory()->for($company)->create([
            'name' => 'Pending Inactive Machine',
            'approval_status' => Machine::APPROVAL_PENDING,
            'operational_status' => Machine::OPERATION_INACTIVE,
        ]);

        $this->actingAs($owner)->get(route('owner.machines.show', $approved))
            ->assertOk()
            ->assertSee('Activate machine')
            ->assertDontSee('Deactivate machine');

        $this->actingAs($owner)->get(route('owner.machines.show', $pending))
            ->assertOk()
            ->assertDontSee('Activate machine')
            ->assertSee('admin approval has not been granted');

        $this->actingAs($owner)->get(route('owner.machines'))
            ->assertOk()
            ->assertSee('Activate')
            ->assertDontSee('Owners cannot change either status');
    }

    public function test_other_owner_is_rejected_with_404(): void
    {
        [, , $machine] = $this->ownerWithMachine(['approval_status' => Machine::APPROVAL_APPROVED]);
        $otherOwner = $this->createUserWithRole(User::ROLE_OWNER);

        $this->actingAs($otherOwner)
            ->patch(route('owner.machines.operational-status.update', $machine), [
                'operational_status' => Machine::OPERATION_ACTIVE,
            ])
            ->assertNotFound();

        $this->assertSame(Machine::OPERATION_INACTIVE, $machine->fresh()->operational_status);
    }

    public function test_guest_and_wrong_roles_are_rejected(): void
    {
        [, , $machine] = $this->ownerWithMachine(['approval_status' => Machine::APPROVAL_APPROVED]);
        $payload = ['operational_status' => Machine::OPERATION_ACTIVE];

        $this->patch(route('owner.machines.operational-status.update', $machine), $payload)
            ->assertRedirect(route('login'));

        foreach ([User::ROLE_BUYER, User::ROLE_ADMIN] as $role) {
            $this->actingAs($this->createUserWithRole($role))
                ->patch(route('owner.machines.operational-status.update', $machine), $payload)
                ->assertForbidden();
        }

        $this->actingAs($this->createUserWithRole(User::ROLE_OWNER, User::STATUS_BLOCKED))
            ->patch(route('owner.machines.operational-status.update', $machine), $payload)
            ->assertForbidden();

        $this->assertSame(Machine::OPERATION_INACTIVE, $machine->fresh()->operational_status);
    }

    public function test_route_uses_auth_and_owner_role_middleware(): void
    {
        $route = Route::getRoutes()->getByName('owner.machines.operational-status.update');
        $this->assertNotNull($route);
        $this->assertContains('auth', $route->gatherMiddleware());
        $this->assertContains('role:'.User::ROLE_OWNER, $route->gatherMiddleware());
        $this->assertContains('PATCH', $route->methods());
    }
}
