<?php

namespace Tests\Feature\Machine;

use App\Models\Booking;
use App\Models\Company;
use App\Models\Machine;
use App\Models\MachineAvailabilityException;
use App\Models\MachineImage;
use App\Models\MachineReservedPeriod;
use App\Models\MachineSpecification;
use App\Models\MachineWeeklySchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class MachineAvailabilityExceptionManagementTest extends TestCase
{
    use CreatesUsersWithRoles;
    use RefreshDatabase;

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
            'exception_date' => now()->addDays(3)->toDateString(),
            'exception_type' => 'closed',
            'reason' => 'Annual maintenance',
        ], $overrides);
    }

    private function createException(Machine $machine, array $overrides = []): MachineAvailabilityException
    {
        $exception = $machine->availabilityExceptions()->make();
        $exception->forceFill(array_merge([
            'exception_date' => now()->addDays(2)->toDateString(),
            'exception_type' => 'closed',
            'start_time' => null,
            'end_time' => null,
            'reason' => 'Holiday',
        ], $overrides));

        $exception->save();

        return $exception;
    }

    private function createBooking(Machine $machine, User $buyer, array $overrides = []): Booking
    {
        $booking = new Booking;
        $booking->forceFill(array_merge([
            'booking_number' => 'BK-EXC-'.$machine->id.'-'.random_int(1, 99999),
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

    private function createSchedule(
        Machine $machine,
        int $dayOfWeek,
        string $startTime,
        string $endTime,
        bool $isActive = true,
    ): MachineWeeklySchedule {
        $schedule = $machine->weeklySchedules()->make();
        $schedule->day_of_week = $dayOfWeek;
        $schedule->forceFill([
            'start_time' => $startTime,
            'end_time' => $endTime,
            'is_active' => $isActive,
        ]);
        $schedule->save();

        return $schedule;
    }

    public function test_owner_can_view_machine_exceptions_and_empty_state(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine(['name' => 'Haas CNC Turning Machine']);

        $this->actingAs($owner)
            ->get(route('owner.availability', ['machine' => $machine->id]))
            ->assertOk()
            ->assertSee('Haas CNC Turning Machine')
            ->assertSee('Availability exceptions')
            ->assertSee('No availability exceptions');

        $this->createException($machine, ['reason' => 'Diwali shutdown']);

        $this->actingAs($owner)
            ->get(route('owner.availability', ['machine' => $machine->id]))
            ->assertOk()
            ->assertSee('Diwali shutdown');
    }

    public function test_owner_can_create_full_day_unavailability_exception(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();

        $this->actingAs($owner)
            ->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload())
            ->assertRedirect(route('owner.availability', ['machine' => $machine->id]))
            ->assertSessionHas('availability_exception_status')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('machine_availability_exceptions', [
            'machine_id' => $machine->id,
            'exception_date' => $this->payload()['exception_date'].' 00:00:00',
            'exception_type' => 'closed',
            'start_time' => null,
            'end_time' => null,
            'reason' => 'Annual maintenance',
        ]);
    }

    public function test_owner_can_create_custom_hours_exception(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();

        $this->actingAs($owner)
            ->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload([
                'exception_type' => 'replace_hours',
                'start_time' => '09:00',
                'end_time' => '13:00',
                'reason' => 'Reduced hours',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('machine_availability_exceptions', [
            'machine_id' => $machine->id,
            'exception_type' => 'replace_hours',
            'start_time' => '09:00:00',
            'end_time' => '13:00:00',
            'reason' => 'Reduced hours',
        ]);
    }

    public function test_owner_can_edit_and_delete_exception(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();
        $exception = $this->createException($machine);

        $this->actingAs($owner)
            ->patch(route('owner.machines.availability-exceptions.update', [$machine, $exception]), $this->payload([
                'exception_type' => 'unavailable_period',
                'start_time' => '14:00',
                'end_time' => '16:00',
                'reason' => 'Servicing window',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('machine_availability_exceptions', [
            'id' => $exception->id,
            'exception_type' => 'unavailable_period',
            'start_time' => '14:00:00',
            'end_time' => '16:00:00',
            'reason' => 'Servicing window',
        ]);

        $this->actingAs($owner)
            ->delete(route('owner.machines.availability-exceptions.destroy', [$machine, $exception]))
            ->assertRedirect(route('owner.availability', ['machine' => $machine->id]))
            ->assertSessionHas('availability_exception_status');

        $this->assertDatabaseMissing('machine_availability_exceptions', ['id' => $exception->id]);
    }

    public function test_invalid_date_is_rejected_and_existing_record_is_preserved(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();
        $existing = $this->createException($machine);

        foreach (['not-a-date', now()->subDay()->toDateString(), '2026-02-30'] as $date) {
            $this->actingAs($owner)
                ->from(route('owner.availability', ['machine' => $machine->id]))
                ->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload(['exception_date' => $date]))
                ->assertRedirect(route('owner.availability', ['machine' => $machine->id]))
                ->assertSessionHasErrors('exception_date', null, 'availabilityExceptionCreate');
        }

        $this->assertDatabaseHas('machine_availability_exceptions', ['id' => $existing->id]);
        $this->assertSame(1, MachineAvailabilityException::count());
    }

    public function test_invalid_times_and_ranges_are_rejected(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();

        $invalid = [
            ['exception_type' => 'replace_hours', 'start_time' => '25:99', 'end_time' => '13:00'],
            ['exception_type' => 'replace_hours', 'start_time' => '9am', 'end_time' => '13:00'],
            ['exception_type' => 'replace_hours', 'start_time' => '10:00', 'end_time' => '10:00'],
            ['exception_type' => 'replace_hours', 'start_time' => '13:00', 'end_time' => '10:00'],
            ['exception_type' => 'replace_hours', 'start_time' => '22:00', 'end_time' => '06:00'],
        ];

        foreach ($invalid as $values) {
            $this->actingAs($owner)
                ->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload($values))
                ->assertSessionHasErrorsIn('availabilityExceptionCreate');
        }

        $this->assertSame(0, MachineAvailabilityException::count());
    }

    public function test_missing_required_fields_and_malformed_input_are_rejected(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();

        $this->actingAs($owner)->post(route('owner.machines.availability-exceptions.store', $machine), [])
            ->assertSessionHasErrors(['exception_date', 'exception_type'], null, 'availabilityExceptionCreate');

        $this->actingAs($owner)->post(route('owner.machines.availability-exceptions.store', $machine), [
            'exception_date' => ['bad'],
            'exception_type' => ['closed'],
            'reason' => ['x'],
        ])->assertSessionHasErrorsIn('availabilityExceptionCreate');

        $this->assertSame(0, MachineAvailabilityException::count());
    }

    public function test_duplicate_date_and_invalid_type_are_rejected(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();
        $date = now()->addDays(5)->toDateString();
        $this->createException($machine, ['exception_date' => $date]);

        $this->actingAs($owner)
            ->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload(['exception_date' => $date]))
            ->assertSessionHasErrors('exception_date', null, 'availabilityExceptionCreate');

        $this->actingAs($owner)
            ->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload(['exception_type' => 'unknown']))
            ->assertSessionHasErrors('exception_type', null, 'availabilityExceptionCreate');

        $this->assertSame(1, MachineAvailabilityException::where('machine_id', $machine->id)->count());
    }

    public function test_binding_booking_conflict_is_rejected(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();
        $buyer = $this->createUserWithRole(User::ROLE_BUYER);
        $booking = $this->createBooking($machine, $buyer);

        $this->actingAs($owner)
            ->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload(['exception_type' => 'closed']))
            ->assertSessionHasErrors('exception_date', null, 'availabilityExceptionCreate');

        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'status' => 'accepted']);
        $this->assertSame(0, MachineAvailabilityException::count());
    }

    public function test_protected_fields_cannot_be_modified(): void
    {
        [$owner, $company, $machine] = $this->ownerWithMachine();
        $otherCompany = Company::factory()->create();

        $this->actingAs($owner)
            ->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload([
                'machine_id' => 99999,
                'company_id' => $otherCompany->id,
                'owner_id' => 99999,
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame($machine->id, MachineAvailabilityException::sole()->machine_id);
        $this->assertSame($company->id, $machine->fresh()->company_id);
    }

    public function test_exception_operations_preserve_related_records_and_statuses(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine([
            'approval_status' => Machine::APPROVAL_APPROVED,
            'operational_status' => Machine::OPERATION_ACTIVE,
        ]);
        $buyer = $this->createUserWithRole(User::ROLE_BUYER);

        $schedule = $machine->weeklySchedules()->create([
            'day_of_week' => 1,
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'is_active' => true,
        ]);
        $reserved = MachineReservedPeriod::query()->forceCreate([
            'machine_id' => $machine->id,
            'reserved_date' => now()->addDays(4)->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'reason' => 'Maintenance',
            'status' => 'active',
        ]);
        $booking = $this->createBooking($machine, $buyer, ['required_date' => now()->addDays(6)->toDateString()]);
        $spec = $machine->specifications()->create(['specification_name' => 'Power', 'specification_value' => '10']);
        $image = $machine->images()->make();
        $image->forceFill(['image_path' => 'machines/'.$machine->id.'/x.jpg', 'sort_order' => 1, 'is_primary' => true])->save();

        $this->actingAs($owner)
            ->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload(['exception_date' => now()->addDays(7)->toDateString()]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('machine_weekly_schedules', ['id' => $schedule->id, 'start_time' => '09:00:00']);
        $this->assertDatabaseHas('machine_reserved_periods', ['id' => $reserved->id]);
        $this->assertDatabaseHas('bookings', ['id' => $booking->id]);
        $this->assertDatabaseHas('machine_specifications', ['id' => $spec->id]);
        $this->assertDatabaseHas('machine_images', ['id' => $image->id]);
        $this->assertSame(Machine::APPROVAL_APPROVED, $machine->fresh()->approval_status);
        $this->assertSame(Machine::OPERATION_ACTIVE, $machine->fresh()->operational_status);
    }

    public function test_transaction_rolls_back_on_write_failure(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();

        $calls = 0;
        MachineAvailabilityException::saving(function () use (&$calls): void {
            $calls++;
            if ($calls === 1) {
                throw new \RuntimeException('Simulated exception write failure.');
            }
        });

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($owner)->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload());
            $this->fail('Expected simulated failure was not thrown.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated exception write failure.', $exception->getMessage());
        } finally {
            MachineAvailabilityException::flushEventListeners();
        }

        $this->assertSame(0, MachineAvailabilityException::count());
    }

    public function test_other_owner_and_incorrect_parent_child_combinations_receive_404(): void
    {
        [, , $machine] = $this->ownerWithMachine();
        $otherOwner = $this->createUserWithRole(User::ROLE_OWNER);
        $otherCompany = Company::factory()->for($otherOwner)->create();
        $otherMachine = Machine::factory()->for($otherCompany)->create();
        $exception = $this->createException($machine);

        $this->actingAs($otherOwner)
            ->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload())
            ->assertNotFound();

        $this->actingAs($otherOwner)
            ->patch(route('owner.machines.availability-exceptions.update', [$machine, $exception]), $this->payload())
            ->assertNotFound();

        $this->actingAs($otherOwner)
            ->delete(route('owner.machines.availability-exceptions.destroy', [$machine, $exception]))
            ->assertNotFound();

        [$owner] = $this->ownerWithMachine();
        $this->actingAs($owner)
            ->patch(route('owner.machines.availability-exceptions.update', [$otherMachine, $exception]), $this->payload())
            ->assertNotFound();

        $this->assertDatabaseHas('machine_availability_exceptions', ['id' => $exception->id]);
    }

    public function test_unauthorized_invalid_payload_returns_404_before_validation(): void
    {
        [$owner] = $this->ownerWithMachine();
        $otherCompany = Company::factory()->for($this->createUserWithRole(User::ROLE_OWNER))->create();
        $otherMachine = Machine::factory()->for($otherCompany)->create();

        $this->actingAs($owner)
            ->post(route('owner.machines.availability-exceptions.store', $otherMachine), [])
            ->assertNotFound();
    }

    public function test_guest_buyer_admin_and_blocked_owner_access_is_rejected(): void
    {
        [, , $machine] = $this->ownerWithMachine();
        $exception = $this->createException($machine);

        $this->post(route('owner.machines.availability-exceptions.store', $machine), [])
            ->assertRedirect(route('login'));

        foreach ([User::ROLE_BUYER, User::ROLE_ADMIN] as $role) {
            $user = $this->createUserWithRole($role);
            $this->actingAs($user)->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload())->assertForbidden();
            $this->actingAs($user)->patch(route('owner.machines.availability-exceptions.update', [$machine, $exception]), $this->payload())->assertForbidden();
            $this->actingAs($user)->delete(route('owner.machines.availability-exceptions.destroy', [$machine, $exception]))->assertForbidden();
        }

        $blocked = $this->createUserWithRole(User::ROLE_OWNER, User::STATUS_BLOCKED);
        $this->actingAs($blocked)->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload())->assertForbidden();
        $this->actingAs($blocked)->patch(route('owner.machines.availability-exceptions.update', [$machine, $exception]), $this->payload())->assertForbidden();
        $this->actingAs($blocked)->delete(route('owner.machines.availability-exceptions.destroy', [$machine, $exception]))->assertForbidden();
    }

    public function test_machine_deletion_removes_exceptions_but_booking_protected_machine_is_not_deleted(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();
        $this->createException($machine);

        $this->actingAs($owner)
            ->delete(route('owner.machines.destroy', $machine))
            ->assertRedirect(route('owner.machines'));

        $this->assertDatabaseMissing('machines', ['id' => $machine->id]);
        $this->assertSame(0, MachineAvailabilityException::where('machine_id', $machine->id)->count());

        [$protectedOwner, , $protected] = $this->ownerWithMachine();
        $buyer = $this->createUserWithRole(User::ROLE_BUYER);
        $this->createBooking($protected, $buyer);
        $exception = $this->createException($protected);

        $this->actingAs($protectedOwner)
            ->delete(route('owner.machines.destroy', $protected))
            ->assertSessionHasErrors('machine_delete');

        $this->assertDatabaseHas('machine_availability_exceptions', ['id' => $exception->id]);
    }

    public function test_routes_use_auth_and_owner_role_middleware(): void
    {
        foreach ([
            'owner.machines.availability-exceptions.store',
            'owner.machines.availability-exceptions.update',
            'owner.machines.availability-exceptions.destroy',
        ] as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route);
            $this->assertContains('auth', $route->gatherMiddleware());
            $this->assertContains('role:'.User::ROLE_OWNER, $route->gatherMiddleware());
        }
    }

    public function test_additional_hours_supporting_binding_booking_cannot_be_deleted_reduced_moved_or_retyped(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();
        $buyer = $this->createUserWithRole(User::ROLE_BUYER);
        $date = now()->addDays(5)->toDateString();
        $destinationDate = now()->addDays(6)->toDateString();

        // The underlying weekly schedule is unavailable on this date.
        $this->createSchedule($machine, Carbon::parse($date)->dayOfWeekIso, '00:00:00', '00:00:00', false);

        $this->actingAs($owner)
            ->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload([
                'exception_date' => $date,
                'exception_type' => 'additional_hours',
                'start_time' => '09:00',
                'end_time' => '14:00',
            ]))
            ->assertSessionHasNoErrors();

        $exception = MachineAvailabilityException::sole();
        $booking = $this->createBooking($machine, $buyer, [
            'required_date' => $date,
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
        ]);

        $this->actingAs($owner)
            ->delete(route('owner.machines.availability-exceptions.destroy', [$machine, $exception]))
            ->assertSessionHasErrors('exception_date', null, 'availabilityExceptionDelete');

        $this->actingAs($owner)
            ->patch(route('owner.machines.availability-exceptions.update', [$machine, $exception]), $this->payload([
                'exception_date' => $date,
                'exception_type' => 'additional_hours',
                'start_time' => '11:00',
                'end_time' => '12:00',
            ]))
            ->assertSessionHasErrors('exception_date', null, 'availabilityExceptionUpdate');

        $this->actingAs($owner)
            ->patch(route('owner.machines.availability-exceptions.update', [$machine, $exception]), $this->payload([
                'exception_date' => $destinationDate,
                'exception_type' => 'additional_hours',
                'start_time' => '09:00',
                'end_time' => '14:00',
            ]))
            ->assertSessionHasErrors('exception_date', null, 'availabilityExceptionUpdate');

        $this->actingAs($owner)
            ->patch(route('owner.machines.availability-exceptions.update', [$machine, $exception]), $this->payload([
                'exception_date' => $date,
                'exception_type' => 'unavailable_period',
                'start_time' => '09:00',
                'end_time' => '14:00',
            ]))
            ->assertSessionHasErrors('exception_date', null, 'availabilityExceptionUpdate');

        $this->assertDatabaseHas('machine_availability_exceptions', [
            'id' => $exception->id,
            'exception_date' => $date.' 00:00:00',
            'exception_type' => 'additional_hours',
            'start_time' => '09:00:00',
            'end_time' => '14:00:00',
        ]);
        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'status' => 'accepted']);
        $this->assertSame(1, MachineAvailabilityException::count());
    }

    public function test_replace_hours_supporting_binding_booking_cannot_be_deleted_or_reduced(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();
        $buyer = $this->createUserWithRole(User::ROLE_BUYER);
        $date = now()->addDays(7)->toDateString();

        $this->createSchedule($machine, Carbon::parse($date)->dayOfWeekIso, '00:00:00', '00:00:00', false);

        $this->actingAs($owner)
            ->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload([
                'exception_date' => $date,
                'exception_type' => 'replace_hours',
                'start_time' => '09:00',
                'end_time' => '14:00',
            ]))
            ->assertSessionHasNoErrors();

        $exception = MachineAvailabilityException::sole();
        $booking = $this->createBooking($machine, $buyer, [
            'required_date' => $date,
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
        ]);

        $this->actingAs($owner)
            ->delete(route('owner.machines.availability-exceptions.destroy', [$machine, $exception]))
            ->assertSessionHasErrors('exception_date', null, 'availabilityExceptionDelete');

        $this->actingAs($owner)
            ->patch(route('owner.machines.availability-exceptions.update', [$machine, $exception]), $this->payload([
                'exception_date' => $date,
                'exception_type' => 'replace_hours',
                'start_time' => '11:00',
                'end_time' => '12:00',
            ]))
            ->assertSessionHasErrors('exception_date', null, 'availabilityExceptionUpdate');

        $this->assertDatabaseHas('machine_availability_exceptions', [
            'id' => $exception->id,
            'start_time' => '09:00:00',
            'end_time' => '14:00:00',
        ]);
        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'status' => 'accepted']);
    }

    public function test_removing_unavailable_period_exception_without_affected_booking_is_allowed(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();
        $buyer = $this->createUserWithRole(User::ROLE_BUYER);
        $date = now()->addDays(8)->toDateString();

        $this->createSchedule($machine, Carbon::parse($date)->dayOfWeekIso, '09:00:00', '17:00:00');

        $this->actingAs($owner)
            ->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload([
                'exception_date' => $date,
                'exception_type' => 'unavailable_period',
                'start_time' => '12:00',
                'end_time' => '13:00',
            ]))
            ->assertSessionHasNoErrors();

        $exception = MachineAvailabilityException::sole();
        $booking = $this->createBooking($machine, $buyer, [
            'required_date' => $date,
            'start_time' => '14:00:00',
            'end_time' => '16:00:00',
        ]);

        $this->actingAs($owner)
            ->delete(route('owner.machines.availability-exceptions.destroy', [$machine, $exception]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('machine_availability_exceptions', ['id' => $exception->id]);
        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'status' => 'accepted']);
    }

    public function test_exception_update_checks_destination_date_booking_impact(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();
        $buyer = $this->createUserWithRole(User::ROLE_BUYER);
        $sourceDate = now()->addDays(9)->toDateString();
        $destinationDate = now()->addDays(10)->toDateString();

        $this->createSchedule($machine, Carbon::parse($sourceDate)->dayOfWeekIso, '09:00:00', '17:00:00');
        if (Carbon::parse($sourceDate)->dayOfWeekIso !== Carbon::parse($destinationDate)->dayOfWeekIso) {
            $this->createSchedule($machine, Carbon::parse($destinationDate)->dayOfWeekIso, '09:00:00', '17:00:00');
        }

        $this->actingAs($owner)
            ->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload([
                'exception_date' => $sourceDate,
                'exception_type' => 'unavailable_period',
                'start_time' => '12:00',
                'end_time' => '13:00',
            ]))
            ->assertSessionHasNoErrors();

        $exception = MachineAvailabilityException::sole();
        $this->createBooking($machine, $buyer, [
            'required_date' => $destinationDate,
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
        ]);

        $this->actingAs($owner)
            ->patch(route('owner.machines.availability-exceptions.update', [$machine, $exception]), $this->payload([
                'exception_date' => $destinationDate,
                'exception_type' => 'unavailable_period',
                'start_time' => '10:00',
                'end_time' => '12:00',
            ]))
            ->assertSessionHasErrors('exception_date', null, 'availabilityExceptionUpdate');

        $this->assertDatabaseHas('machine_availability_exceptions', [
            'id' => $exception->id,
            'exception_date' => $sourceDate.' 00:00:00',
            'start_time' => '12:00:00',
            'end_time' => '13:00:00',
        ]);
    }

    public function test_only_project_booking_statuses_reserve_capacity(): void
    {
        $binding = ['pending', 'accepted', 'payment_pending', 'confirmed', 'in_progress', 'completed'];
        $nonBinding = ['rejected', 'cancelled'];

        foreach ($binding as $status) {
            [$owner, , $machine] = $this->ownerWithMachine();
            $buyer = $this->createUserWithRole(User::ROLE_BUYER);
            $this->createBooking($machine, $buyer, ['status' => $status]);

            $this->actingAs($owner)
                ->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload(['exception_type' => 'closed']))
                ->assertSessionHasErrors('exception_date', null, 'availabilityExceptionCreate');
        }

        foreach ($nonBinding as $status) {
            [$owner, , $machine] = $this->ownerWithMachine();
            $buyer = $this->createUserWithRole(User::ROLE_BUYER);
            $this->createBooking($machine, $buyer, [
                'status' => $status,
                'booking_number' => 'BK-NONBINDING-'.strtoupper($status).'-'.$machine->id,
            ]);

            $this->actingAs($owner)
                ->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload(['exception_type' => 'closed']))
                ->assertSessionHasNoErrors();
        }
    }

    public function test_unrelated_machines_and_dates_do_not_create_false_conflicts(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();
        [, , $otherMachine] = $this->ownerWithMachine();
        $buyer = $this->createUserWithRole(User::ROLE_BUYER);
        $date = now()->addDays(11)->toDateString();

        $this->createBooking($machine, $buyer, ['required_date' => now()->addDays(12)->toDateString()]);
        $this->createBooking($otherMachine, $buyer, [
            'required_date' => $date,
            'booking_number' => 'BK-OTHER-MACHINE',
        ]);

        $this->actingAs($owner)
            ->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload([
                'exception_date' => $date,
                'exception_type' => 'closed',
            ]))
            ->assertSessionHasNoErrors();
    }

    public function test_exception_boundaries_touching_a_booking_are_consistent(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();
        $buyer = $this->createUserWithRole(User::ROLE_BUYER);
        $date = now()->addDays(13)->toDateString();

        $this->createSchedule($machine, Carbon::parse($date)->dayOfWeekIso, '09:00:00', '17:00:00');
        $this->createBooking($machine, $buyer, [
            'required_date' => $date,
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
        ]);

        $this->actingAs($owner)
            ->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload([
                'exception_date' => $date,
                'exception_type' => 'unavailable_period',
                'start_time' => '12:00',
                'end_time' => '14:00',
            ]))
            ->assertSessionHasNoErrors();

        [$overlapOwner, , $overlapMachine] = $this->ownerWithMachine();
        $this->createSchedule($overlapMachine, Carbon::parse($date)->dayOfWeekIso, '09:00:00', '17:00:00');
        $this->createBooking($overlapMachine, $buyer, [
            'required_date' => $date,
            'booking_number' => 'BK-BOUNDARY-OVERLAP',
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
        ]);

        $this->actingAs($overlapOwner)
            ->post(route('owner.machines.availability-exceptions.store', $overlapMachine), $this->payload([
                'exception_date' => $date,
                'exception_type' => 'unavailable_period',
                'start_time' => '11:00',
                'end_time' => '13:00',
            ]))
            ->assertSessionHasErrors('exception_date', null, 'availabilityExceptionCreate');
    }

    public function test_today_validation_uses_booking_business_timezone(): void
    {
        // 23:30 UTC is already 05:00 on the next IST business day.
        Carbon::setTestNow(Carbon::parse('2026-12-15 23:30:00', 'UTC'));

        try {
            $this->assertSame('UTC', config('app.timezone'));
            $this->assertSame('Asia/Kolkata', config('app.booking_timezone'));

            [$owner, , $machine] = $this->ownerWithMachine();

            $this->actingAs($owner)
                ->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload([
                    'exception_date' => '2026-12-16',
                ]))
                ->assertSessionHasNoErrors();

            $this->actingAs($owner)
                ->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload([
                    'exception_date' => '2026-12-15',
                ]))
                ->assertSessionHasErrors('exception_date', null, 'availabilityExceptionCreate');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_failed_create_reopens_only_the_matching_form(): void
    {
        [$owner, , $machine] = $this->ownerWithMachine();
        $exception = $this->createException($machine, ['reason' => 'Stored reason']);

        $html = $this->actingAs($owner)
            ->from(route('owner.availability', ['machine' => $machine->id]))
            ->followingRedirects()
            ->post(route('owner.machines.availability-exceptions.store', $machine), $this->payload([
                'exception_date' => now()->subDay()->toDateString(),
                'reason' => 'Leaked create reason',
            ]))
            ->getContent();

        $this->assertStringContainsString('class="collapse show" id="add-exception-form"', $html);
        $this->assertStringNotContainsString('class="collapse show" id="edit-exception-'.$exception->id.'"', $html);
        $this->assertStringContainsString('id="owner-exception-create-validation-alert"', $html);
        $this->assertStringNotContainsString('id="owner-availability-validation-alert"', $html);
    }
}
