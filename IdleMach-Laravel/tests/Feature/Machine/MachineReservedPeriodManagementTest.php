<?php

namespace Tests\Feature\Machine;

use App\Models\Booking;
use App\Models\Company;
use App\Models\Machine;
use App\Models\MachineAvailabilityException;
use App\Models\MachineReservedPeriod;
use App\Models\MachineWeeklySchedule;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class MachineReservedPeriodManagementTest extends TestCase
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

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'reserved_date' => now()->addDays(3)->toDateString(),
            'start_time' => '10:00',
            'end_time' => '12:00',
            'reason' => 'Offline production',
        ], $overrides);
    }

    private function createPeriod(Machine $machine, array $overrides = []): MachineReservedPeriod
    {
        $period = $machine->reservedPeriods()->make();
        $period->forceFill(array_merge([
            'reserved_date' => now()->addDays(2)->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
            'reason' => 'Maintenance',
            'status' => MachineReservedPeriod::STATUS_ACTIVE,
        ], $overrides));
        $period->save();

        return $period;
    }

    private function createBooking(Machine $machine, User $buyer, array $overrides = []): Booking
    {
        $booking = new Booking;
        $booking->forceFill(array_merge([
            'booking_number' => 'BK-RP-'.$machine->id.'-'.random_int(1, 99999),
            'machine_id' => $machine->id,
            'buyer_id' => $buyer->id,
            'required_date' => now()->addDays(3)->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'required_hours' => 2,
            'work_description' => 'Existing booking',
            'hourly_rate' => 500,
            'total_amount' => 1000,
            'status' => 'accepted',
        ], $overrides));
        $booking->save();

        return $booking;
    }

    public function test_owner_can_view_reserved_periods_and_empty_state(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine(['name' => 'Mazak Turning Centre']);

        $this->actingAs($owner)
            ->get(route('owner.availability', ['machine' => $machine->id]))
            ->assertOk()
            ->assertSee('Reserved periods')
            ->assertSee('No reserved periods');

        $this->createPeriod($machine, ['reason' => 'Customer tooling reservation']);

        $this->actingAs($owner)
            ->get(route('owner.availability', ['machine' => $machine->id]))
            ->assertOk()
            ->assertSee('Customer tooling reservation')
            ->assertSee('Active');
    }

    public function test_owner_can_create_reserved_period_with_server_controlled_fields(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();

        $this->actingAs($owner)
            ->post(route('owner.machines.reserved-periods.store', $machine), $this->payload([
                'machine_id' => 99999,
                'company_id' => 99999,
                'status' => 'inactive',
            ]))
            ->assertRedirect(route('owner.availability', ['machine' => $machine->id]))
            ->assertSessionHas('reserved_period_status')
            ->assertSessionHasNoErrors();

        $period = MachineReservedPeriod::sole();
        $this->assertSame($machine->id, $period->machine_id);
        $this->assertSame(MachineReservedPeriod::STATUS_ACTIVE, $period->status);
        $this->assertSame('10:00:00', $period->start_time);
        $this->assertSame('12:00:00', $period->end_time);
        $this->assertSame('Offline production', $period->reason);
    }

    public function test_owner_can_edit_and_remove_reserved_period(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();
        $period = $this->createPeriod($machine);

        $this->actingAs($owner)
            ->patch(route('owner.machines.reserved-periods.update', [$machine, $period]), $this->payload([
                'start_time' => '13:00',
                'end_time' => '15:00',
                'reason' => 'Preventive servicing',
                'status' => 'inactive',
            ]))
            ->assertRedirect(route('owner.availability', ['machine' => $machine->id]))
            ->assertSessionHas('reserved_period_status')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('machine_reserved_periods', [
            'id' => $period->id,
            'machine_id' => $machine->id,
            'status' => 'active',
            'start_time' => '13:00:00',
            'end_time' => '15:00:00',
            'reason' => 'Preventive servicing',
        ]);

        $this->actingAs($owner)
            ->delete(route('owner.machines.reserved-periods.destroy', [$machine, $period]))
            ->assertRedirect(route('owner.availability', ['machine' => $machine->id]))
            ->assertSessionHas('reserved_period_status');

        $this->assertDatabaseMissing('machine_reserved_periods', ['id' => $period->id]);
    }

    public function test_overlapping_active_periods_are_rejected_and_adjoining_periods_are_allowed(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();
        $date = now()->addDays(4)->toDateString();
        $this->createPeriod($machine, [
            'reserved_date' => $date,
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
        ]);

        foreach ([
            ['10:00', '11:00'],
            ['11:00', '13:00'],
            ['09:00', '12:30'],
            ['10:30', '11:30'],
        ] as $times) {
            $this->actingAs($owner)
                ->post(route('owner.machines.reserved-periods.store', $machine), $this->payload([
                    'reserved_date' => $date,
                    'start_time' => $times[0],
                    'end_time' => $times[1],
                ]))
                ->assertSessionHasErrors('start_time', null, 'reservedPeriodCreate');
        }

        $this->actingAs($owner)
            ->post(route('owner.machines.reserved-periods.store', $machine), $this->payload([
                'reserved_date' => $date,
                'start_time' => '08:00',
                'end_time' => '10:00',
            ]))
            ->assertSessionHasNoErrors();

        $this->actingAs($owner)
            ->post(route('owner.machines.reserved-periods.store', $machine), $this->payload([
                'reserved_date' => $date,
                'start_time' => '12:00',
                'end_time' => '14:00',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame(3, MachineReservedPeriod::where('machine_id', $machine->id)->count());
    }

    public function test_editing_a_period_does_not_conflict_with_itself(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();
        $period = $this->createPeriod($machine);

        $this->actingAs($owner)
            ->patch(route('owner.machines.reserved-periods.update', [$machine, $period]), $this->payload([
                'start_time' => '09:30',
                'end_time' => '10:30',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('machine_reserved_periods', [
            'id' => $period->id,
            'start_time' => '09:30:00',
            'end_time' => '10:30:00',
        ]);
    }

    public function test_invalid_dates_times_and_ranges_are_rejected(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();

        foreach (['not-a-date', now()->subDay()->toDateString(), '2026-02-30'] as $date) {
            $this->actingAs($owner)
                ->post(route('owner.machines.reserved-periods.store', $machine), $this->payload(['reserved_date' => $date]))
                ->assertSessionHasErrors('reserved_date', null, 'reservedPeriodCreate');
        }

        foreach ([
            ['25:99', '13:00'],
            ['9am', '13:00'],
            ['10:00', '10:00'],
            ['13:00', '10:00'],
            ['22:00', '06:00'],
        ] as $times) {
            $this->actingAs($owner)
                ->post(route('owner.machines.reserved-periods.store', $machine), $this->payload([
                    'start_time' => $times[0],
                    'end_time' => $times[1],
                ]))
                ->assertSessionHasErrorsIn('reservedPeriodCreate');
        }

        $this->actingAs($owner)
            ->post(route('owner.machines.reserved-periods.store', $machine), [])
            ->assertSessionHasErrors(['reserved_date', 'start_time', 'end_time'], null, 'reservedPeriodCreate');

        $this->actingAs($owner)
            ->post(route('owner.machines.reserved-periods.store', $machine), [
                'reserved_date' => ['bad'],
                'start_time' => ['10:00'],
                'end_time' => ['12:00'],
                'reason' => ['x'],
            ])
            ->assertSessionHasErrorsIn('reservedPeriodCreate');

        $this->assertSame(0, MachineReservedPeriod::count());
    }

    public function test_binding_booking_conflict_is_rejected_but_non_booking_windows_are_allowed(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();
        $buyer = $this->createUserWithRole(User::ROLE_BUYER);
        $booking = $this->createBooking($machine, $buyer);

        $this->actingAs($owner)
            ->post(route('owner.machines.reserved-periods.store', $machine), $this->payload())
            ->assertSessionHasErrors('reserved_date', null, 'reservedPeriodCreate');

        $this->actingAs($owner)
            ->post(route('owner.machines.reserved-periods.store', $machine), $this->payload([
                'start_time' => '12:00',
                'end_time' => '14:00',
            ]))
            ->assertSessionHasNoErrors();

        $cancelled = $this->createBooking($machine, $buyer, [
            'booking_number' => 'BK-RP-CANCELLED',
            'status' => 'cancelled',
            'start_time' => '15:00:00',
            'end_time' => '16:00:00',
        ]);

        $this->actingAs($owner)
            ->post(route('owner.machines.reserved-periods.store', $machine), $this->payload([
                'start_time' => '15:00',
                'end_time' => '16:00',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'status' => 'accepted']);
        $this->assertDatabaseHas('bookings', ['id' => $cancelled->id, 'status' => 'cancelled']);
    }

    public function test_only_project_booking_statuses_reserve_capacity(): void
    {
        $binding = ['pending', 'accepted', 'payment_pending', 'confirmed', 'in_progress', 'completed'];
        $nonBinding = ['rejected', 'cancelled'];

        foreach ($binding as $status) {
            [$owner, , $machine] = $this->ownerWithMachine();
            $buyer = $this->createUserWithRole(User::ROLE_BUYER);
            $this->createBooking($machine, $buyer, [
                'status' => $status,
                'booking_number' => 'BK-RP-STATUS-'.strtoupper($status).'-'.$machine->id,
            ]);

            $this->actingAs($owner)
                ->post(route('owner.machines.reserved-periods.store', $machine), $this->payload())
                ->assertSessionHasErrors('reserved_date', null, 'reservedPeriodCreate');
        }

        foreach ($nonBinding as $status) {
            [$owner, , $machine] = $this->ownerWithMachine();
            $buyer = $this->createUserWithRole(User::ROLE_BUYER);
            $this->createBooking($machine, $buyer, [
                'status' => $status,
                'booking_number' => 'BK-RP-STATUS-'.strtoupper($status).'-'.$machine->id,
            ]);

            $this->actingAs($owner)
                ->post(route('owner.machines.reserved-periods.store', $machine), $this->payload())
                ->assertSessionHasNoErrors();
        }
    }

    public function test_reserved_period_operations_preserve_booking_payment_and_other_machine_records(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine([
            'approval_status' => Machine::APPROVAL_APPROVED,
            'operational_status' => Machine::OPERATION_ACTIVE,
        ]);
        $buyer = $this->createUserWithRole(User::ROLE_BUYER);
        $booking = $this->createBooking($machine, $buyer, [
            'required_date' => now()->addDays(8)->toDateString(),
            'status' => 'confirmed',
        ]);
        $payment = Payment::query()->forceCreate([
            'booking_id' => $booking->id,
            'payment_reference' => 'PAY-RP-TEST',
            'amount' => 1000,
            'payment_method' => 'demo',
            'status' => 'successful',
        ]);
        $schedule = $machine->weeklySchedules()->create([
            'day_of_week' => 2,
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'is_active' => true,
        ]);
        $exception = $machine->availabilityExceptions()->create([
            'exception_date' => now()->addDays(9)->toDateString(),
            'exception_type' => 'closed',
            'reason' => 'Holiday',
        ]);

        $this->actingAs($owner)
            ->post(route('owner.machines.reserved-periods.store', $machine), $this->payload(['reason' => 'Offline job']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'status' => 'confirmed']);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'successful']);
        $this->assertDatabaseHas('machine_weekly_schedules', ['id' => $schedule->id, 'start_time' => '09:00:00']);
        $this->assertDatabaseHas('machine_availability_exceptions', ['id' => $exception->id, 'reason' => 'Holiday']);
        $this->assertSame(Machine::APPROVAL_APPROVED, $machine->fresh()->approval_status);
        $this->assertSame(Machine::OPERATION_ACTIVE, $machine->fresh()->operational_status);
    }

    public function test_transaction_rolls_back_on_write_failure(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();

        $calls = 0;
        MachineReservedPeriod::saving(function () use (&$calls): void {
            $calls++;
            if ($calls === 1) {
                throw new \RuntimeException('Simulated reserved period write failure.');
            }
        });

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($owner)->post(route('owner.machines.reserved-periods.store', $machine), $this->payload());
            $this->fail('Expected simulated failure was not thrown.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated reserved period write failure.', $exception->getMessage());
        } finally {
            MachineReservedPeriod::flushEventListeners();
        }

        $this->assertSame(0, MachineReservedPeriod::count());
    }

    public function test_other_owner_and_wrong_child_receive_404(): void
    {
        [, , $machine] = $this->ownerWithMachine();
        $otherOwner = $this->createUserWithRole(User::ROLE_OWNER);
        $otherMachine = Machine::factory()->for(Company::factory()->for($otherOwner)->create())->create();
        $period = $this->createPeriod($machine);

        $this->actingAs($otherOwner)
            ->post(route('owner.machines.reserved-periods.store', $machine), $this->payload())
            ->assertNotFound();
        $this->actingAs($otherOwner)
            ->patch(route('owner.machines.reserved-periods.update', [$machine, $period]), $this->payload())
            ->assertNotFound();
        $this->actingAs($otherOwner)
            ->delete(route('owner.machines.reserved-periods.destroy', [$machine, $period]))
            ->assertNotFound();

        [$owner] = $this->ownerWithMachine();
        $this->actingAs($owner)
            ->patch(route('owner.machines.reserved-periods.update', [$otherMachine, $period]), $this->payload())
            ->assertNotFound();
        $this->actingAs($owner)
            ->delete(route('owner.machines.reserved-periods.destroy', [$otherMachine, $period]))
            ->assertNotFound();

        $this->assertDatabaseHas('machine_reserved_periods', ['id' => $period->id]);
    }

    public function test_guest_buyer_admin_and_blocked_owner_are_rejected(): void
    {
        [, , $machine] = $this->ownerWithMachine();
        $period = $this->createPeriod($machine);

        $this->post(route('owner.machines.reserved-periods.store', $machine), [])
            ->assertRedirect(route('login'));

        foreach ([User::ROLE_BUYER, User::ROLE_ADMIN] as $role) {
            $user = $this->createUserWithRole($role);
            $this->actingAs($user)->post(route('owner.machines.reserved-periods.store', $machine), $this->payload())->assertForbidden();
            $this->actingAs($user)->patch(route('owner.machines.reserved-periods.update', [$machine, $period]), $this->payload())->assertForbidden();
            $this->actingAs($user)->delete(route('owner.machines.reserved-periods.destroy', [$machine, $period]))->assertForbidden();
        }

        $blocked = $this->createUserWithRole(User::ROLE_OWNER, User::STATUS_BLOCKED);
        $this->actingAs($blocked)->post(route('owner.machines.reserved-periods.store', $machine), $this->payload())->assertForbidden();
        $this->actingAs($blocked)->patch(route('owner.machines.reserved-periods.update', [$machine, $period]), $this->payload())->assertForbidden();
        $this->actingAs($blocked)->delete(route('owner.machines.reserved-periods.destroy', [$machine, $period]))->assertForbidden();
    }

    public function test_machine_deletion_removes_periods_but_booking_protected_machine_is_not_deleted(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();
        $this->createPeriod($machine);

        $this->actingAs($owner)
            ->delete(route('owner.machines.destroy', $machine))
            ->assertRedirect(route('owner.machines'));

        $this->assertDatabaseMissing('machines', ['id' => $machine->id]);
        $this->assertSame(0, MachineReservedPeriod::where('machine_id', $machine->id)->count());

        [$protectedOwner, , $protected] = $this->ownerWithMachine();
        $buyer = $this->createUserWithRole(User::ROLE_BUYER);
        $this->createBooking($protected, $buyer);
        $period = $this->createPeriod($protected);

        $this->actingAs($protectedOwner)
            ->delete(route('owner.machines.destroy', $protected))
            ->assertSessionHasErrors('machine_delete');

        $this->assertDatabaseHas('machine_reserved_periods', ['id' => $period->id]);
    }

    public function test_routes_use_auth_and_owner_role_middleware(): void
    {
        foreach ([
            'owner.machines.reserved-periods.store',
            'owner.machines.reserved-periods.update',
            'owner.machines.reserved-periods.destroy',
        ] as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route);
            $this->assertContains('auth', $route->gatherMiddleware());
            $this->assertContains('role:'.User::ROLE_OWNER, $route->gatherMiddleware());
        }
    }
}
