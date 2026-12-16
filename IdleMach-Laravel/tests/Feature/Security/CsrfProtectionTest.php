<?php

namespace Tests\Feature\Security;

use App\Models\Company;
use App\Models\Machine;
use App\Models\MachineAvailabilityException;
use App\Models\MachineImage;
use App\Models\MachineReservedPeriod;
use App\Models\MachineSpecification;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CsrfProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(PreventRequestForgery::class, TestPreventRequestForgery::class);
    }

    protected function tearDown(): void
    {
        PreventRequestForgery::flushState();

        parent::tearDown();
    }

    public function test_login_store_rejects_missing_csrf_token(): void
    {
        $this->startSession();

        $response = $this->post(route('login.store'), [
            'email' => 'missing@example.com',
            'password' => 'password123!',
        ], [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
    }

    public function test_login_store_rejects_invalid_csrf_token(): void
    {
        $this->startSession();

        $response = $this->post(route('login.store'), [
            'email' => 'invalid@example.com',
            'password' => 'password123!',
            '_token' => 'invalid-token',
        ], [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
    }

    public function test_login_store_accepts_valid_csrf_token_and_reaches_normal_validation(): void
    {
        $this->startSession();

        $response = $this->post(route('login.store'), [
            'email' => 'not-an-email',
            'password' => 'password123!',
            '_token' => csrf_token(),
        ], [
            'Accept' => 'text/html',
        ]);

        $response->assertSessionHasErrors('email');
        $response->assertStatus(302);
    }

    public function test_register_store_rejects_missing_csrf_token(): void
    {
        $this->startSession();

        $response = $this->post(route('register.store'), $this->registrationPayload(), [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
    }

    public function test_register_store_rejects_invalid_csrf_token(): void
    {
        $this->startSession();

        $response = $this->post(route('register.store'), $this->registrationPayload([
            '_token' => 'invalid-token',
        ]), [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
    }

    public function test_register_store_accepts_valid_csrf_token_and_reaches_normal_behavior(): void
    {
        $this->startSession();

        $response = $this->post(route('register.store'), $this->registrationPayload([
            '_token' => csrf_token(),
        ]), [
            'Accept' => 'text/html',
        ]);

        $response->assertRedirect(route('buyer.dashboard'));
        $this->assertAuthenticated();
    }

    public function test_logout_rejects_missing_csrf_token(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->startSession();

        $response = $this->post(route('logout'), [], [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
        $this->assertAuthenticatedAs($user);
    }

    public function test_logout_rejects_invalid_csrf_token(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->startSession();

        $response = $this->post(route('logout'), [
            '_token' => 'invalid-token',
        ], [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
        $this->assertAuthenticatedAs($user);
    }

    public function test_logout_accepts_valid_csrf_token_and_reaches_normal_behavior(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->startSession();

        $response = $this->post(route('logout'), [
            '_token' => csrf_token(),
        ], [
            'Accept' => 'text/html',
        ]);

        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_machine_image_upload_rejects_missing_csrf_token(): void
    {
        [$owner, $machine] = $this->ownerWithMachine();

        $this->actingAs($owner);
        $this->startSession();

        $response = $this->post(route('owner.machines.images.store', $machine), [], [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
        $this->assertDatabaseMissing('machine_images', ['machine_id' => $machine->id]);
    }

    public function test_machine_image_delete_rejects_missing_csrf_token(): void
    {
        [$owner, $machine, $image] = $this->ownerWithMachine(withImage: true);

        $this->actingAs($owner);
        $this->startSession();

        $response = $this->delete(route('owner.machines.images.destroy', [$machine, $image]), [], [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
        $this->assertDatabaseHas('machine_images', ['id' => $image->id]);
    }

    public function test_primary_image_change_rejects_missing_csrf_token(): void
    {
        [$owner, $machine, $image] = $this->ownerWithMachine(withImage: true);

        $this->actingAs($owner);
        $this->startSession();

        $response = $this->patch(route('owner.machines.images.primary', [$machine, $image]), [], [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
        $this->assertFalse($image->fresh()->is_primary);
    }

    public function test_specification_creation_rejects_missing_csrf_token(): void
    {
        [$owner, $machine] = $this->ownerWithMachine();

        $this->actingAs($owner);
        $this->startSession();

        $response = $this->post(route('owner.machines.specifications.store', $machine), [
            'specification_name' => 'Spindle Speed',
            'specification_value' => '4000 RPM',
        ], [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
        $this->assertDatabaseMissing('machine_specifications', ['machine_id' => $machine->id]);
    }

    public function test_specification_update_rejects_missing_csrf_token(): void
    {
        [$owner, $machine] = $this->ownerWithMachine();
        $specification = $this->createSpecification($machine, [
            'specification_name' => 'Spindle Speed',
            'specification_value' => '4000 RPM',
        ]);

        $this->actingAs($owner);
        $this->startSession();

        $response = $this->patch(route('owner.machines.specifications.update', [$machine, $specification]), [
            'specification_name' => 'Spindle Speed',
            'specification_value' => '4500 RPM',
        ], [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
        $this->assertDatabaseHas('machine_specifications', [
            'id' => $specification->id,
            'specification_value' => '4000 RPM',
        ]);
    }

    public function test_specification_deletion_rejects_missing_csrf_token(): void
    {
        [$owner, $machine] = $this->ownerWithMachine();
        $specification = $this->createSpecification($machine);

        $this->actingAs($owner);
        $this->startSession();

        $response = $this->delete(route('owner.machines.specifications.destroy', [$machine, $specification]), [], [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
        $this->assertDatabaseHas('machine_specifications', ['id' => $specification->id]);
    }

    public function test_weekly_schedule_update_rejects_missing_csrf_token(): void
    {
        [$owner, $machine] = $this->ownerWithMachine();
        $this->seedWeeklySchedule($machine);

        $this->actingAs($owner);
        $this->startSession();

        $response = $this->patch(route('owner.machines.weekly-schedule.update', $machine), $this->weeklySchedulePayload([
            1 => ['is_available' => '1', 'start_time' => '10:00', 'end_time' => '17:00'],
        ]), [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
        $this->assertDatabaseHas('machine_weekly_schedules', [
            'machine_id' => $machine->id,
            'day_of_week' => 1,
            'start_time' => '09:00:00',
            'end_time' => '18:00:00',
            'is_active' => true,
        ]);
    }

    public function test_weekly_schedule_update_rejects_invalid_csrf_token(): void
    {
        [$owner, $machine] = $this->ownerWithMachine();
        $this->seedWeeklySchedule($machine);

        $this->actingAs($owner);
        $this->startSession();

        $payload = $this->weeklySchedulePayload([
            1 => ['is_available' => '1', 'start_time' => '10:00', 'end_time' => '17:00'],
        ]);
        $payload['_token'] = 'invalid-token';

        $response = $this->patch(route('owner.machines.weekly-schedule.update', $machine), $payload, [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
        $this->assertDatabaseHas('machine_weekly_schedules', [
            'machine_id' => $machine->id,
            'day_of_week' => 1,
            'start_time' => '09:00:00',
            'end_time' => '18:00:00',
            'is_active' => true,
        ]);
    }

    public function test_availability_exception_creation_rejects_missing_and_invalid_csrf_token(): void
    {
        [$owner, $machine] = $this->ownerWithMachine();

        $this->actingAs($owner);
        $this->startSession();

        $payload = $this->availabilityExceptionPayload();

        $this->post(route('owner.machines.availability-exceptions.store', $machine), $payload, [
            'Accept' => 'text/html',
        ])->assertStatus(419);

        $payload['_token'] = 'invalid-token';

        $this->post(route('owner.machines.availability-exceptions.store', $machine), $payload, [
            'Accept' => 'text/html',
        ])->assertStatus(419);

        $this->assertDatabaseMissing('machine_availability_exceptions', ['machine_id' => $machine->id]);
    }

    public function test_availability_exception_update_and_delete_reject_missing_and_invalid_csrf_token(): void
    {
        [$owner, $machine] = $this->ownerWithMachine();
        $exception = $this->createAvailabilityException($machine);

        $this->actingAs($owner);
        $this->startSession();

        $updatePayload = $this->availabilityExceptionPayload([
            'reason' => 'Tampered without CSRF',
        ]);

        $this->patch(route('owner.machines.availability-exceptions.update', [$machine, $exception]), $updatePayload, [
            'Accept' => 'text/html',
        ])->assertStatus(419);

        $updatePayload['_token'] = 'invalid-token';

        $this->patch(route('owner.machines.availability-exceptions.update', [$machine, $exception]), $updatePayload, [
            'Accept' => 'text/html',
        ])->assertStatus(419);

        $this->delete(route('owner.machines.availability-exceptions.destroy', [$machine, $exception]), [], [
            'Accept' => 'text/html',
        ])->assertStatus(419);

        $this->delete(route('owner.machines.availability-exceptions.destroy', [$machine, $exception]), [
            '_token' => 'invalid-token',
        ], [
            'Accept' => 'text/html',
        ])->assertStatus(419);

        $this->assertDatabaseHas('machine_availability_exceptions', [
            'id' => $exception->id,
            'reason' => 'Holiday',
        ]);
    }

    public function test_reserved_period_creation_rejects_missing_and_invalid_csrf_token(): void
    {
        [$owner, $machine] = $this->ownerWithMachine();

        $this->actingAs($owner);
        $this->startSession();

        $payload = $this->reservedPeriodPayload();

        $this->post(route('owner.machines.reserved-periods.store', $machine), $payload, [
            'Accept' => 'text/html',
        ])->assertStatus(419);

        $payload['_token'] = 'invalid-token';

        $this->post(route('owner.machines.reserved-periods.store', $machine), $payload, [
            'Accept' => 'text/html',
        ])->assertStatus(419);

        $this->assertDatabaseMissing('machine_reserved_periods', ['machine_id' => $machine->id]);
    }

    public function test_reserved_period_update_and_delete_reject_missing_and_invalid_csrf_token(): void
    {
        [$owner, $machine] = $this->ownerWithMachine();
        $period = $this->createReservedPeriod($machine);

        $this->actingAs($owner);
        $this->startSession();

        $updatePayload = $this->reservedPeriodPayload([
            'reason' => 'Tampered without CSRF',
        ]);

        $this->patch(route('owner.machines.reserved-periods.update', [$machine, $period]), $updatePayload, [
            'Accept' => 'text/html',
        ])->assertStatus(419);

        $updatePayload['_token'] = 'invalid-token';

        $this->patch(route('owner.machines.reserved-periods.update', [$machine, $period]), $updatePayload, [
            'Accept' => 'text/html',
        ])->assertStatus(419);

        $this->delete(route('owner.machines.reserved-periods.destroy', [$machine, $period]), [], [
            'Accept' => 'text/html',
        ])->assertStatus(419);

        $this->delete(route('owner.machines.reserved-periods.destroy', [$machine, $period]), [
            '_token' => 'invalid-token',
        ], [
            'Accept' => 'text/html',
        ])->assertStatus(419);

        $this->assertDatabaseHas('machine_reserved_periods', [
            'id' => $period->id,
            'reason' => 'Maintenance',
        ]);
    }

    public function test_operational_status_update_rejects_missing_and_invalid_csrf_token(): void
    {
        [$owner, $machine] = $this->ownerWithMachine();
        $machine->forceFill(['approval_status' => Machine::APPROVAL_APPROVED])->save();

        $this->actingAs($owner);
        $this->startSession();

        $payload = ['operational_status' => Machine::OPERATION_ACTIVE];

        $this->patch(route('owner.machines.operational-status.update', $machine), $payload, [
            'Accept' => 'text/html',
        ])->assertStatus(419);

        $payload['_token'] = 'invalid-token';

        $this->patch(route('owner.machines.operational-status.update', $machine), $payload, [
            'Accept' => 'text/html',
        ])->assertStatus(419);

        $this->assertSame(Machine::OPERATION_INACTIVE, $machine->fresh()->operational_status);
    }

    /**
     * @return array{0: User, 1: Machine, 2: MachineImage|null}
     */
    private function ownerWithMachine(bool $withImage = false): array
    {
        $owner = User::factory()->create();
        $owner->forceFill([
            'role' => User::ROLE_OWNER,
            'status' => User::STATUS_ACTIVE,
        ])->save();

        $company = Company::factory()->for($owner)->create();
        $machine = Machine::factory()->for($company)->create();

        if (! $withImage) {
            return [$owner, $machine, null];
        }

        $image = $machine->images()->make();
        $image->forceFill([
            'image_path' => 'machines/'.$machine->id.'/csrf.jpg',
            'is_primary' => false,
            'sort_order' => 1,
        ])->save();

        return [$owner, $machine, $image];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createSpecification(Machine $machine, array $overrides = []): MachineSpecification
    {
        $specification = $machine->specifications()->make();
        $specification->forceFill(array_merge([
            'specification_name' => 'Motor Power',
            'specification_value' => '15 kW',
            'unit' => 'kW',
            'sort_order' => 1,
        ], $overrides));
        $specification->save();

        return $specification;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function registrationPayload(array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'CSRF Buyer',
            'email' => 'csrf.buyer@example.com',
            'phone' => '+91 98765 43210',
            'password' => 'Str0ng!Pass',
            'confirm_password' => 'Str0ng!Pass',
            'role' => User::ROLE_BUYER,
            'terms' => 'on',
        ], $overrides);
    }

    /**
     * @param  array<int, array{is_available?: string, start_time?: string, end_time?: string}>  $dayOverrides
     * @return array{schedule: array<int, array{is_available: string, start_time: string, end_time: string}>}
     */
    private function weeklySchedulePayload(array $dayOverrides = []): array
    {
        $schedule = [
            1 => ['is_available' => '1', 'start_time' => '09:00', 'end_time' => '18:00'],
            2 => ['is_available' => '1', 'start_time' => '09:00', 'end_time' => '18:00'],
            3 => ['is_available' => '1', 'start_time' => '09:00', 'end_time' => '18:00'],
            4 => ['is_available' => '1', 'start_time' => '09:00', 'end_time' => '18:00'],
            5 => ['is_available' => '1', 'start_time' => '09:00', 'end_time' => '18:00'],
            6 => ['is_available' => '1', 'start_time' => '09:00', 'end_time' => '14:00'],
            7 => ['is_available' => '0', 'start_time' => '', 'end_time' => ''],
        ];

        foreach ($dayOverrides as $day => $values) {
            $schedule[$day] = array_merge($schedule[$day], $values);
        }

        return ['schedule' => $schedule];
    }

    private function seedWeeklySchedule(Machine $machine): void
    {
        $defaults = [
            1 => ['09:00:00', '18:00:00', true],
            2 => ['09:00:00', '18:00:00', true],
            3 => ['09:00:00', '18:00:00', true],
            4 => ['09:00:00', '18:00:00', true],
            5 => ['09:00:00', '18:00:00', true],
            6 => ['09:00:00', '14:00:00', true],
            7 => ['00:00:00', '00:00:00', false],
        ];

        foreach ($defaults as $day => [$start, $end, $active]) {
            $schedule = $machine->weeklySchedules()->make();
            $schedule->day_of_week = $day;
            $schedule->forceFill([
                'start_time' => $start,
                'end_time' => $end,
                'is_active' => $active,
            ]);
            $schedule->save();
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function availabilityExceptionPayload(array $overrides = []): array
    {
        return array_merge([
            'exception_date' => now()->addDays(3)->toDateString(),
            'exception_type' => 'closed',
            'reason' => 'Holiday',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function reservedPeriodPayload(array $overrides = []): array
    {
        return array_merge([
            'reserved_date' => now()->addDays(4)->toDateString(),
            'start_time' => '09:00',
            'end_time' => '11:00',
            'reason' => 'Maintenance',
        ], $overrides);
    }

    private function createAvailabilityException(Machine $machine): MachineAvailabilityException
    {
        $exception = $machine->availabilityExceptions()->make();
        $exception->forceFill([
            'exception_date' => now()->addDays(2)->toDateString(),
            'exception_type' => 'closed',
            'reason' => 'Holiday',
        ]);
        $exception->save();

        return $exception;
    }

    private function createReservedPeriod(Machine $machine): MachineReservedPeriod
    {
        $period = $machine->reservedPeriods()->make();
        $period->forceFill([
            'reserved_date' => now()->addDays(2)->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
            'reason' => 'Maintenance',
            'status' => MachineReservedPeriod::STATUS_ACTIVE,
        ]);
        $period->save();

        return $period;
    }
}

class TestPreventRequestForgery extends PreventRequestForgery
{
    protected function runningUnitTests()
    {
        return false;
    }
}
