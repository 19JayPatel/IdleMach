<?php

namespace Tests\Feature\Machine;

use App\Models\Booking;
use App\Models\Company;
use App\Models\Machine;
use App\Models\MachineAvailabilityException;
use App\Models\MachineReservedPeriod;
use App\Models\MachineWeeklySchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class MachineWeeklyScheduleManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_open_availability_page_and_only_sees_own_machines(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        Machine::factory()->for($company)->create(['name' => 'Own CNC', 'machine_code' => 'MCH-OWN001']);
        Machine::factory()->for(Company::factory())->create(['name' => 'Other CNC', 'machine_code' => 'MCH-OTHER1']);

        $response = $this->actingAs($owner)->get(route('owner.availability'));

        $response->assertOk();
        $response->assertSee('Own CNC');
        $response->assertSee('MCH-OWN001');
        $response->assertDontSee('Other CNC');
        $response->assertDontSee('MCH-OTHER1');
        $response->assertSee('Weekly schedule');
    }

    public function test_owner_without_machines_sees_empty_state(): void
    {
        [$owner] = $this->ownerWithCompany();

        $this->actingAs($owner)
            ->get(route('owner.availability'))
            ->assertOk()
            ->assertSee('No machines available')
            ->assertSee('Add machine');
    }

    public function test_owner_can_view_existing_weekly_schedule_for_selected_machine(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create(['name' => 'Schedule Machine']);

        $this->createSchedule($machine, 1, '09:00:00', '18:00:00', true);
        $this->createSchedule($machine, 2, '10:00:00', '16:00:00', true);
        $this->createSchedule($machine, 7, '00:00:00', '00:00:00', false);

        $response = $this->actingAs($owner)->get(route('owner.availability', ['machine' => $machine->id]));

        $response->assertOk();
        $response->assertSee('Schedule Machine');
        $response->assertSee('value="09:00"', false);
        $response->assertSee('value="18:00"', false);
        $response->assertSee('value="10:00"', false);
        $response->assertSee('value="16:00"', false);
    }

    public function test_owner_can_save_complete_weekly_schedule(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)
            ->patch(route('owner.machines.weekly-schedule.update', $machine), $this->sampleSchedulePayload())
            ->assertRedirect(route('owner.availability', ['machine' => $machine->id]))
            ->assertSessionHas('availability_status', 'Weekly availability saved successfully.')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('machine_weekly_schedules', 7);
        $this->assertDatabaseHas('machine_weekly_schedules', [
            'machine_id' => $machine->id,
            'day_of_week' => 1,
            'start_time' => '09:00:00',
            'end_time' => '18:00:00',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('machine_weekly_schedules', [
            'machine_id' => $machine->id,
            'day_of_week' => 7,
            'is_active' => false,
        ]);
    }

    public function test_owner_can_update_existing_schedule_disable_and_enable_days(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)
            ->patch(route('owner.machines.weekly-schedule.update', $machine), $this->sampleSchedulePayload())
            ->assertSessionHasNoErrors();

        $updated = $this->sampleSchedulePayload();
        $updated['schedule'][1]['start_time'] = '10:00';
        $updated['schedule'][1]['end_time'] = '17:00';
        $updated['schedule'][3]['is_available'] = '0';
        $updated['schedule'][3]['start_time'] = '';
        $updated['schedule'][3]['end_time'] = '';
        $updated['schedule'][7]['is_available'] = '1';
        $updated['schedule'][7]['start_time'] = '10:00';
        $updated['schedule'][7]['end_time'] = '13:00';

        $this->actingAs($owner)
            ->patch(route('owner.machines.weekly-schedule.update', $machine), $updated)
            ->assertRedirect(route('owner.availability', ['machine' => $machine->id]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('machine_weekly_schedules', 7);
        $this->assertDatabaseHas('machine_weekly_schedules', [
            'machine_id' => $machine->id,
            'day_of_week' => 1,
            'start_time' => '10:00:00',
            'end_time' => '17:00:00',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('machine_weekly_schedules', [
            'machine_id' => $machine->id,
            'day_of_week' => 3,
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('machine_weekly_schedules', [
            'machine_id' => $machine->id,
            'day_of_week' => 7,
            'start_time' => '10:00:00',
            'end_time' => '13:00:00',
            'is_active' => true,
        ]);
    }

    public function test_owner_can_save_all_days_as_unavailable(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $payload = ['schedule' => []];
        foreach (range(1, 7) as $day) {
            $payload['schedule'][$day] = ['is_available' => '0', 'start_time' => '', 'end_time' => ''];
        }

        $this->actingAs($owner)
            ->patch(route('owner.machines.weekly-schedule.update', $machine), $payload)
            ->assertSessionHasNoErrors();

        $this->assertSame(7, MachineWeeklySchedule::where('machine_id', $machine->id)->count());
        $this->assertSame(0, MachineWeeklySchedule::where('machine_id', $machine->id)->where('is_active', true)->count());
    }

    public function test_saved_values_persist_after_reload_and_machine_selection_is_preserved(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create(['name' => 'Persist Machine']);

        $this->actingAs($owner)
            ->patch(route('owner.machines.weekly-schedule.update', $machine), $this->sampleSchedulePayload())
            ->assertRedirect(route('owner.availability', ['machine' => $machine->id]));

        $response = $this->actingAs($owner)->get(route('owner.availability', ['machine' => $machine->id]));
        $response->assertOk();
        $response->assertSee('Persist Machine');
        $response->assertSee('value="09:00"', false);
    }

    public function test_different_machines_have_independent_schedules(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machineA = Machine::factory()->for($company)->create(['name' => 'Machine A']);
        $machineB = Machine::factory()->for($company)->create(['name' => 'Machine B']);

        $payloadA = $this->sampleSchedulePayload();
        $payloadB = $this->sampleSchedulePayload();
        $payloadB['schedule'][1]['start_time'] = '11:00';
        $payloadB['schedule'][1]['end_time'] = '15:00';

        $this->actingAs($owner)->patch(route('owner.machines.weekly-schedule.update', $machineA), $payloadA)->assertSessionHasNoErrors();
        $this->actingAs($owner)->patch(route('owner.machines.weekly-schedule.update', $machineB), $payloadB)->assertSessionHasNoErrors();

        $this->assertDatabaseHas('machine_weekly_schedules', ['machine_id' => $machineA->id, 'day_of_week' => 1, 'start_time' => '09:00:00']);
        $this->assertDatabaseHas('machine_weekly_schedules', ['machine_id' => $machineB->id, 'day_of_week' => 1, 'start_time' => '11:00:00']);
    }

    public function test_machine_without_schedule_receives_proper_empty_state(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create(['name' => 'No Schedule Machine']);

        $response = $this->actingAs($owner)->get(route('owner.availability', ['machine' => $machine->id]));

        $response->assertOk();
        $response->assertSee('No Schedule Machine');
        $response->assertSee('Save weekly schedule');
        $this->assertSame(0, MachineWeeklySchedule::where('machine_id', $machine->id)->count());
    }

    public function test_invalid_day_identifier_is_rejected(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $payload = $this->sampleSchedulePayload();
        $payload['schedule'][99] = ['is_available' => '1', 'start_time' => '09:00', 'end_time' => '17:00'];
        unset($payload['schedule'][7]);

        $this->actingAs($owner)
            ->from(route('owner.availability', ['machine' => $machine->id]))
            ->patch(route('owner.machines.weekly-schedule.update', $machine), $payload)
            ->assertRedirect(route('owner.availability', ['machine' => $machine->id]))
            ->assertSessionHasErrors('schedule');

        $this->assertDatabaseCount('machine_weekly_schedules', 0);
    }


    public function test_unexpected_day_entries_are_rejected(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $payload = $this->sampleSchedulePayload();
        $payload['schedule'][8] = ['is_available' => false, 'start_time' => null, 'end_time' => null];
        unset($payload['schedule'][7]);

        $response = $this->from(route('owner.availability', ['machine' => $machine->id]))
            ->actingAs($owner)
            ->patch(route('owner.machines.weekly-schedule.update', $machine), $payload);

        $response->assertRedirect(route('owner.availability', ['machine' => $machine->id]));
        $response->assertSessionHasErrors(['schedule']);
        $this->assertDatabaseCount('machine_weekly_schedules', 0);
    }
    public function test_missing_required_days_are_rejected(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)
            ->from(route('owner.availability', ['machine' => $machine->id]))
            ->patch(route('owner.machines.weekly-schedule.update', $machine), ['schedule' => [1 => ['is_available' => '1', 'start_time' => '09:00', 'end_time' => '17:00']]])
            ->assertRedirect(route('owner.availability', ['machine' => $machine->id]))
            ->assertSessionHasErrors('schedule');

        $this->assertDatabaseCount('machine_weekly_schedules', 0);
    }

    public function test_invalid_availability_flag_is_rejected(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $payload = $this->sampleSchedulePayload();
        $payload['schedule'][1]['is_available'] = 'maybe';

        $this->actingAs($owner)
            ->from(route('owner.availability', ['machine' => $machine->id]))
            ->patch(route('owner.machines.weekly-schedule.update', $machine), $payload)
            ->assertRedirect(route('owner.availability', ['machine' => $machine->id]))
            ->assertSessionHasErrors('schedule.1.is_available');
    }

    public function test_missing_start_or_end_time_is_rejected_for_available_day(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $payload = $this->sampleSchedulePayload();
        $payload['schedule'][1]['start_time'] = '';
        $this->actingAs($owner)
            ->from(route('owner.availability', ['machine' => $machine->id]))
            ->patch(route('owner.machines.weekly-schedule.update', $machine), $payload)
            ->assertRedirect(route('owner.availability', ['machine' => $machine->id]))
            ->assertSessionHasErrors('schedule.1.start_time');

        $payload = $this->sampleSchedulePayload();
        $payload['schedule'][2]['end_time'] = '';
        $this->actingAs($owner)
            ->from(route('owner.availability', ['machine' => $machine->id]))
            ->patch(route('owner.machines.weekly-schedule.update', $machine), $payload)
            ->assertRedirect(route('owner.availability', ['machine' => $machine->id]))
            ->assertSessionHasErrors('schedule.2.end_time');
    }

    public function test_invalid_time_formats_are_rejected(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $payload = $this->sampleSchedulePayload();
        $payload['schedule'][1]['start_time'] = '25:99';
        $this->actingAs($owner)
            ->from(route('owner.availability', ['machine' => $machine->id]))
            ->patch(route('owner.machines.weekly-schedule.update', $machine), $payload)
            ->assertRedirect(route('owner.availability', ['machine' => $machine->id]))
            ->assertSessionHasErrors('schedule.1.start_time');

        $payload = $this->sampleSchedulePayload();
        $payload['schedule'][1]['start_time'] = '9am';
        $this->actingAs($owner)
            ->from(route('owner.availability', ['machine' => $machine->id]))
            ->patch(route('owner.machines.weekly-schedule.update', $machine), $payload)
            ->assertRedirect(route('owner.availability', ['machine' => $machine->id]))
            ->assertSessionHasErrors('schedule.1.start_time');
    }

    public function test_end_time_earlier_than_start_time_is_rejected(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $payload = $this->sampleSchedulePayload();
        $payload['schedule'][3]['start_time'] = '18:00';
        $payload['schedule'][3]['end_time'] = '09:00';

        $this->actingAs($owner)
            ->from(route('owner.availability', ['machine' => $machine->id]))
            ->patch(route('owner.machines.weekly-schedule.update', $machine), $payload)
            ->assertRedirect(route('owner.availability', ['machine' => $machine->id]))
            ->assertSessionHasErrors('schedule.3.end_time');

        $this->assertDatabaseCount('machine_weekly_schedules', 0);
    }

    public function test_equal_start_and_end_times_are_rejected(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $payload = $this->sampleSchedulePayload();
        $payload['schedule'][4]['start_time'] = '10:00';
        $payload['schedule'][4]['end_time'] = '10:00';

        $this->actingAs($owner)
            ->from(route('owner.availability', ['machine' => $machine->id]))
            ->patch(route('owner.machines.weekly-schedule.update', $machine), $payload)
            ->assertRedirect(route('owner.availability', ['machine' => $machine->id]))
            ->assertSessionHasErrors('schedule.4.end_time');
    }

    public function test_overnight_range_is_rejected(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $payload = $this->sampleSchedulePayload();
        $payload['schedule'][5]['start_time'] = '22:00';
        $payload['schedule'][5]['end_time'] = '06:00';

        $this->actingAs($owner)
            ->from(route('owner.availability', ['machine' => $machine->id]))
            ->patch(route('owner.machines.weekly-schedule.update', $machine), $payload)
            ->assertRedirect(route('owner.availability', ['machine' => $machine->id]))
            ->assertSessionHasErrors('schedule.5.end_time');
    }

    public function test_malformed_schedule_input_is_rejected_without_500(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)
            ->from(route('owner.availability', ['machine' => $machine->id]))
            ->patch(route('owner.machines.weekly-schedule.update', $machine), ['schedule' => 'not-an-array'])
            ->assertRedirect(route('owner.availability', ['machine' => $machine->id]))
            ->assertSessionHasErrors('schedule');

        $this->actingAs($owner)
            ->from(route('owner.availability', ['machine' => $machine->id]))
            ->patch(route('owner.machines.weekly-schedule.update', $machine), ['schedule' => [1 => 'bad']])
            ->assertRedirect(route('owner.availability', ['machine' => $machine->id]))
            ->assertSessionHasErrors();
    }

    public function test_validation_failure_preserves_existing_saved_schedule(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $this->actingAs($owner)->patch(route('owner.machines.weekly-schedule.update', $machine), $this->sampleSchedulePayload())->assertSessionHasNoErrors();

        $bad = $this->sampleSchedulePayload();
        $bad['schedule'][1]['start_time'] = '18:00';
        $bad['schedule'][1]['end_time'] = '09:00';

        $this->actingAs($owner)
            ->from(route('owner.availability', ['machine' => $machine->id]))
            ->patch(route('owner.machines.weekly-schedule.update', $machine), $bad)
            ->assertRedirect(route('owner.availability', ['machine' => $machine->id]))
            ->assertSessionHasErrors('schedule.1.end_time');

        $this->assertDatabaseHas('machine_weekly_schedules', [
            'machine_id' => $machine->id,
            'day_of_week' => 1,
            'start_time' => '09:00:00',
            'end_time' => '18:00:00',
            'is_active' => true,
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        [, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $this->get(route('owner.availability'))->assertRedirect(route('login'));
        $this->patch(route('owner.machines.weekly-schedule.update', $machine), $this->sampleSchedulePayload())
            ->assertRedirect(route('login'));
    }

    public function test_buyer_and_admin_cannot_manage_owner_weekly_schedules(): void
    {
        [, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        foreach ([$this->createUserWithRole(User::ROLE_BUYER), $this->createUserWithRole(User::ROLE_ADMIN)] as $user) {
            $this->actingAs($user)->get(route('owner.availability'))->assertForbidden();
            $this->actingAs($user)->patch(route('owner.machines.weekly-schedule.update', $machine), $this->sampleSchedulePayload())->assertForbidden();
        }
    }

    public function test_blocked_owner_cannot_manage_weekly_schedules(): void
    {
        $owner = $this->createUserWithRole(User::ROLE_OWNER, User::STATUS_BLOCKED);
        $company = Company::factory()->for($owner)->create();
        $machine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)->get(route('owner.availability'))->assertForbidden();
        $this->actingAs($owner)->patch(route('owner.machines.weekly-schedule.update', $machine), $this->sampleSchedulePayload())->assertForbidden();
    }

    public function test_owner_cannot_view_or_update_another_owners_machine_schedule(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        Machine::factory()->for($company)->create(['name' => 'Own Visible Machine']);
        $otherCompany = Company::factory()->for($this->createUserWithRole(User::ROLE_OWNER))->create();
        $otherMachine = Machine::factory()->for($otherCompany)->create(['name' => 'Secret Machine']);

        $response = $this->actingAs($owner)->get(route('owner.availability', ['machine' => $otherMachine->id]));
        $response->assertNotFound();
        $response->assertDontSee('Secret Machine');
        $response->assertDontSee('Own Visible Machine');

        $this->actingAs($owner)
            ->patch(route('owner.machines.weekly-schedule.update', $otherMachine), $this->sampleSchedulePayload())
            ->assertNotFound();

        $this->assertDatabaseCount('machine_weekly_schedules', 0);
    }

    public function test_unauthorized_machine_returns_404_before_validation_errors(): void
    {
        [$owner] = $this->ownerWithCompany();
        $otherCompany = Company::factory()->for($this->createUserWithRole(User::ROLE_OWNER))->create();
        $otherMachine = Machine::factory()->for($otherCompany)->create();

        $this->actingAs($owner)
            ->patch(route('owner.machines.weekly-schedule.update', $otherMachine), ['schedule' => 'bad'])
            ->assertNotFound();
    }


    public function test_availability_page_without_machine_param_selects_first_owned_machine(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $first = Machine::factory()->for($company)->create(['name' => 'Alpha Machine']);
        Machine::factory()->for($company)->create(['name' => 'Zulu Machine']);

        $response = $this->actingAs($owner)->get(route('owner.availability'));

        $response->assertOk();
        $response->assertViewHas('selectedMachine', fn ($machine) => (int) $machine->id === (int) $first->id);
        $response->assertSee('Editing schedule for');
        $response->assertSee('Alpha Machine');
    }

    public function test_availability_page_returns_404_for_other_owners_explicit_machine_selection(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $ownMachine = Machine::factory()->for($company)->create(['name' => 'Own Machine']);
        [, $otherCompany] = $this->ownerWithCompany('other-owner@example.com');
        $otherMachine = Machine::factory()->for($otherCompany)->create(['name' => 'Other Machine']);

        $this->actingAs($owner)
            ->get(route('owner.availability', ['machine' => $otherMachine->id]))
            ->assertNotFound();

        $response = $this->actingAs($owner)->get(route('owner.availability'));
        $response->assertOk();
        $response->assertViewHas('selectedMachine', fn ($machine) => (int) $machine->id === (int) $ownMachine->id);
    }

    public function test_availability_page_returns_404_for_nonexistent_explicit_machine_selection(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        Machine::factory()->for($company)->create(['name' => 'Own Machine']);

        $this->actingAs($owner)
            ->get(route('owner.availability', ['machine' => 999999]))
            ->assertNotFound();
    }

    public function test_availability_page_returns_404_for_malformed_machine_query_parameter(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        Machine::factory()->for($company)->create(['name' => 'Own Machine']);

        $this->actingAs($owner)->get(route('owner.availability', ['machine' => 'abc']))->assertNotFound();
        $this->actingAs($owner)->get(route('owner.availability', ['machine' => ['1']]))->assertNotFound();
        $this->actingAs($owner)->get(route('owner.availability', ['machine' => '-1']))->assertNotFound();
        $this->actingAs($owner)->get(route('owner.availability', ['machine' => '1;drop']))->assertNotFound();
    }

    public function test_availability_page_does_not_fallback_when_explicit_machine_is_unauthorized(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        Machine::factory()->for($company)->create(['name' => 'Own Machine']);
        [, $otherCompany] = $this->ownerWithCompany('other-owner@example.com');
        $otherMachine = Machine::factory()->for($otherCompany)->create(['name' => 'Other Machine']);

        $response = $this->actingAs($owner)->get(route('owner.availability', ['machine' => $otherMachine->id]));
        $response->assertNotFound();
        $response->assertDontSee('Own Machine');
    }
    public function test_client_supplied_machine_or_company_ids_cannot_change_ownership(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $otherCompany = Company::factory()->for($this->createUserWithRole(User::ROLE_OWNER))->create();

        $payload = $this->sampleSchedulePayload();
        $payload['machine_id'] = 9999;
        $payload['company_id'] = $otherCompany->id;

        $this->actingAs($owner)->patch(route('owner.machines.weekly-schedule.update', $machine), $payload)->assertSessionHasNoErrors();

        $this->assertSame(7, MachineWeeklySchedule::where('machine_id', $machine->id)->count());
        $this->assertSame(0, MachineWeeklySchedule::where('machine_id', '!=', $machine->id)->count());
        $this->assertSame($company->id, $machine->fresh()->company_id);
    }

    public function test_schedule_update_does_not_modify_machine_approval_or_operational_status(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $admin = $this->createUserWithRole(User::ROLE_ADMIN);
        $machine = Machine::factory()->for($company)->create([
            'approval_status' => Machine::APPROVAL_APPROVED,
            'operational_status' => Machine::OPERATION_ACTIVE,
            'approved_by' => $admin->id,
            'approved_at' => now()->subDay(),
        ]);

        $this->actingAs($owner)->patch(route('owner.machines.weekly-schedule.update', $machine), $this->sampleSchedulePayload())->assertSessionHasNoErrors();

        $fresh = $machine->fresh();
        $this->assertSame(Machine::APPROVAL_APPROVED, $fresh->approval_status);
        $this->assertSame(Machine::OPERATION_ACTIVE, $fresh->operational_status);
        $this->assertSame($admin->id, $fresh->approved_by);
    }

    public function test_schedule_update_preserves_exceptions_reserved_periods_and_bookings(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $buyer = $this->createUserWithRole(User::ROLE_BUYER);

        $exception = MachineAvailabilityException::query()->forceCreate([
            'machine_id' => $machine->id,
            'exception_date' => now()->addDays(3)->toDateString(),
            'exception_type' => 'closed',
            'start_time' => null,
            'end_time' => null,
            'reason' => 'Holiday',
        ]);

        $reserved = MachineReservedPeriod::query()->forceCreate([
            'machine_id' => $machine->id,
            'reserved_date' => now()->addDays(4)->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'reason' => 'Maintenance',
            'status' => 'active',
        ]);

        $booking = Booking::query()->forceCreate([
            'booking_number' => 'BK-SCHED-001',
            'machine_id' => $machine->id,
            'buyer_id' => $buyer->id,
            'required_date' => now()->addDays(5)->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
            'required_hours' => 2,
            'work_description' => 'Test booking',
            'hourly_rate' => 500,
            'total_amount' => 1000,
            'status' => 'pending',
        ]);

        $this->actingAs($owner)->patch(route('owner.machines.weekly-schedule.update', $machine), $this->sampleSchedulePayload())->assertSessionHasNoErrors();

        $this->assertDatabaseHas('machine_availability_exceptions', ['id' => $exception->id, 'reason' => 'Holiday']);
        $this->assertDatabaseHas('machine_reserved_periods', ['id' => $reserved->id, 'reason' => 'Maintenance']);
        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'status' => 'pending']);
    }

    public function test_updating_one_machine_does_not_affect_another_machine_schedule(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machineA = Machine::factory()->for($company)->create();
        $machineB = Machine::factory()->for($company)->create();
        $this->createSchedule($machineB, 1, '08:00:00', '12:00:00', true);

        $this->actingAs($owner)->patch(route('owner.machines.weekly-schedule.update', $machineA), $this->sampleSchedulePayload())->assertSessionHasNoErrors();

        $this->assertDatabaseHas('machine_weekly_schedules', ['machine_id' => $machineB->id, 'day_of_week' => 1, 'start_time' => '08:00:00']);
        $this->assertSame(1, MachineWeeklySchedule::where('machine_id', $machineB->id)->count());
    }

    public function test_successful_machine_deletion_removes_weekly_schedules(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $this->actingAs($owner)->patch(route('owner.machines.weekly-schedule.update', $machine), $this->sampleSchedulePayload())->assertSessionHasNoErrors();

        $this->actingAs($owner)->delete(route('owner.machines.destroy', $machine))->assertRedirect(route('owner.machines'));

        $this->assertDatabaseMissing('machines', ['id' => $machine->id]);
        $this->assertSame(0, MachineWeeklySchedule::where('machine_id', $machine->id)->count());
    }

    public function test_machine_deletion_blocked_by_bookings_preserves_weekly_schedules(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $buyer = $this->createUserWithRole(User::ROLE_BUYER);
        $machine = Machine::factory()->for($company)->create();
        $this->actingAs($owner)->patch(route('owner.machines.weekly-schedule.update', $machine), $this->sampleSchedulePayload())->assertSessionHasNoErrors();

        Booking::query()->forceCreate([
            'booking_number' => 'BK-SCHED-002',
            'machine_id' => $machine->id,
            'buyer_id' => $buyer->id,
            'required_date' => now()->addDays(2)->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'required_hours' => 2,
            'work_description' => 'Blocking booking',
            'hourly_rate' => 500,
            'total_amount' => 1000,
            'status' => 'pending',
        ]);

        $this->actingAs($owner)
            ->from(route('owner.machines'))
            ->delete(route('owner.machines.destroy', $machine))
            ->assertRedirect(route('owner.machines'))
            ->assertSessionHasErrors('machine_delete');

        $this->assertDatabaseHas('machines', ['id' => $machine->id]);
        $this->assertSame(7, MachineWeeklySchedule::where('machine_id', $machine->id)->count());
    }

    public function test_schedule_update_rolls_back_when_a_write_fails(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $this->actingAs($owner)->patch(route('owner.machines.weekly-schedule.update', $machine), $this->sampleSchedulePayload())->assertSessionHasNoErrors();

        $failing = $this->sampleSchedulePayload();
        $failing['schedule'][1]['start_time'] = '07:00';
        $failing['schedule'][1]['end_time'] = '11:00';
        $failing['schedule'][2]['start_time'] = '07:00';
        $failing['schedule'][2]['end_time'] = '11:00';

        $original = MachineWeeklySchedule::query()->where('machine_id', $machine->id)->orderBy('day_of_week')->get()->map(fn (MachineWeeklySchedule $sch): array => [
            'day_of_week' => $sch->day_of_week,
            'start_time' => $sch->start_time,
            'end_time' => $sch->end_time,
            'is_active' => (bool) $sch->is_active,
        ])->all();

        $calls = 0;
        MachineWeeklySchedule::saving(function () use (&$calls): void {
            $calls++;
            if ($calls >= 2) {
                throw new \RuntimeException('Simulated schedule write failure.');
            }
        });

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($owner)->patch(route('owner.machines.weekly-schedule.update', $machine), $failing);
            $this->fail('Expected simulated failure was not thrown.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated schedule write failure.', $exception->getMessage());
        } finally {
            MachineWeeklySchedule::flushEventListeners();
        }

        $after = MachineWeeklySchedule::query()->where('machine_id', $machine->id)->orderBy('day_of_week')->get()->map(fn (MachineWeeklySchedule $sch): array => [
            'day_of_week' => $sch->day_of_week,
            'start_time' => $sch->start_time,
            'end_time' => $sch->end_time,
            'is_active' => (bool) $sch->is_active,
        ])->all();

        $this->assertSame($original, $after);
    }


    public function test_repeated_schedule_updates_do_not_create_duplicate_day_records(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $payload = $this->sampleSchedulePayload();
        $this->actingAs($owner)->patch(route('owner.machines.weekly-schedule.update', $machine), $payload)->assertSessionHasNoErrors();
        $payload['schedule'][1]['start_time'] = '07:30';
        $payload['schedule'][1]['end_time'] = '16:30';
        $payload['schedule'][2]['is_available'] = false;
        $payload['schedule'][2]['start_time'] = null;
        $payload['schedule'][2]['end_time'] = null;
        $this->actingAs($owner)->patch(route('owner.machines.weekly-schedule.update', $machine), $payload)->assertSessionHasNoErrors();
        $this->actingAs($owner)->patch(route('owner.machines.weekly-schedule.update', $machine), $payload)->assertSessionHasNoErrors();

        $this->assertDatabaseCount('machine_weekly_schedules', 7);
        $this->assertSame(1, MachineWeeklySchedule::query()->where('machine_id', $machine->id)->where('day_of_week', 1)->count());
        $this->assertSame(1, MachineWeeklySchedule::query()->where('machine_id', $machine->id)->where('day_of_week', 2)->count());
        $this->assertDatabaseHas('machine_weekly_schedules', [
            'machine_id' => $machine->id,
            'day_of_week' => 1,
            'start_time' => '07:30:00',
            'end_time' => '16:30:00',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('machine_weekly_schedules', [
            'machine_id' => $machine->id,
            'day_of_week' => 2,
            'start_time' => '00:00:00',
            'end_time' => '00:00:00',
            'is_active' => false,
        ]);
    }

    public function test_update_preserves_other_machine_records_and_makes_no_cross_machine_mutations(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machineA = Machine::factory()->for($company)->create(['name' => 'Machine A']);
        $machineB = Machine::factory()->for($company)->create(['name' => 'Machine B']);

        $payloadA = $this->sampleSchedulePayload();
        $payloadB = $this->sampleSchedulePayload();
        $payloadB['schedule'][1]['start_time'] = '10:00';
        $payloadB['schedule'][1]['end_time'] = '12:00';
        $this->actingAs($owner)->patch(route('owner.machines.weekly-schedule.update', $machineA), $payloadA)->assertSessionHasNoErrors();
        $this->actingAs($owner)->patch(route('owner.machines.weekly-schedule.update', $machineB), $payloadB)->assertSessionHasNoErrors();

        $beforeA = MachineWeeklySchedule::query()->where('machine_id', $machineA->id)->orderBy('day_of_week')->get()->map(fn (MachineWeeklySchedule $sch): array => [
            'day_of_week' => $sch->day_of_week,
            'start_time' => $sch->start_time,
            'end_time' => $sch->end_time,
            'is_active' => (bool) $sch->is_active,
        ])->all();

        $payloadB['schedule'][1]['start_time'] = '11:00';
        $payloadB['schedule'][1]['end_time'] = '13:00';
        $this->actingAs($owner)->patch(route('owner.machines.weekly-schedule.update', $machineB), $payloadB)->assertSessionHasNoErrors();

        $afterA = MachineWeeklySchedule::query()->where('machine_id', $machineA->id)->orderBy('day_of_week')->get()->map(fn (MachineWeeklySchedule $sch): array => [
            'day_of_week' => $sch->day_of_week,
            'start_time' => $sch->start_time,
            'end_time' => $sch->end_time,
            'is_active' => (bool) $sch->is_active,
        ])->all();

        $this->assertSame($beforeA, $afterA);
        $this->assertDatabaseHas('machine_weekly_schedules', ['machine_id' => $machineB->id, 'day_of_week' => 1, 'start_time' => '11:00:00', 'end_time' => '13:00:00', 'is_active' => true]);
    }

    public function test_schedule_update_preserves_machine_images_and_specifications(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $spec = $machine->specifications()->create([
            'specification_name' => 'Capacity',
            'specification_value' => '500kg',
        ]);
        $image = $machine->images()->make();
        $image->forceFill([
            'image_path' => 'machines/test-image.jpg',
            'sort_order' => 1,
            'is_primary' => true,
        ])->save();

        $specBefore = $spec->only(['id', 'machine_id', 'specification_name', 'specification_value']);
        $imageBefore = $image->only(['id', 'machine_id', 'image_path', 'sort_order', 'is_primary']);

        $this->actingAs($owner)
            ->patch(route('owner.machines.weekly-schedule.update', $machine), $this->sampleSchedulePayload())
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('machine_specifications', $specBefore);
        $this->assertDatabaseHas('machine_images', array_merge($imageBefore, ['is_primary' => 1]));
    }

    public function test_update_blocks_when_existing_multiple_periods_exist_and_preserves_them(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $machine->weeklySchedules()->create(['day_of_week' => 1, 'start_time' => '08:00:00', 'end_time' => '12:00:00', 'is_active' => true]);
        $machine->weeklySchedules()->create(['day_of_week' => 1, 'start_time' => '13:00:00', 'end_time' => '17:00:00', 'is_active' => true]);

        $response = $this->from(route('owner.availability', ['machine' => $machine->id]))
            ->actingAs($owner)
            ->patch(route('owner.machines.weekly-schedule.update', $machine), $this->sampleSchedulePayload());

        $response->assertRedirect(route('owner.availability', ['machine' => $machine->id]));
        $response->assertSessionHasErrors(['schedule']);

        $this->assertSame(2, MachineWeeklySchedule::query()->where('machine_id', $machine->id)->where('day_of_week', 1)->count());
        $this->assertDatabaseHas('machine_weekly_schedules', ['machine_id' => $machine->id, 'day_of_week' => 1, 'start_time' => '08:00:00', 'end_time' => '12:00:00']);
        $this->assertDatabaseHas('machine_weekly_schedules', ['machine_id' => $machine->id, 'day_of_week' => 1, 'start_time' => '13:00:00', 'end_time' => '17:00:00']);
    }
    public function test_route_uses_auth_and_owner_role_middleware(): void
    {
        $index = Route::getRoutes()->getByName('owner.availability');
        $update = Route::getRoutes()->getByName('owner.machines.weekly-schedule.update');

        $this->assertNotNull($index);
        $this->assertNotNull($update);
        $this->assertContains('auth', $index->gatherMiddleware());
        $this->assertContains('role:'.User::ROLE_OWNER, $index->gatherMiddleware());
        $this->assertContains('auth', $update->gatherMiddleware());
        $this->assertContains('role:'.User::ROLE_OWNER, $update->gatherMiddleware());
    }

    public function test_machine_availability_page_shows_link_from_machine_details(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)
            ->get(route('owner.machines.show', $machine))
            ->assertOk()
            ->assertSee(route('owner.availability', ['machine' => $machine->id]), false);
    }

    /**
     * @return array{0: User, 1: Company}
     */
    private function ownerWithCompany(): array
    {
        $owner = $this->createUserWithRole(User::ROLE_OWNER);
        $company = Company::factory()->for($owner)->create();

        return [$owner, $company];
    }

    private function createUserWithRole(string $role, string $status = User::STATUS_ACTIVE): User
    {
        $user = User::factory()->create();
        $user->forceFill([
            'role' => $role,
            'status' => $status,
        ])->save();

        return $user;
    }

    /**
     * @return array{schedule: array<int, array{is_available: string, start_time: string, end_time: string}>}
     */
    private function sampleSchedulePayload(): array
    {
        return [
            'schedule' => [
                1 => ['is_available' => '1', 'start_time' => '09:00', 'end_time' => '18:00'],
                2 => ['is_available' => '1', 'start_time' => '09:00', 'end_time' => '18:00'],
                3 => ['is_available' => '1', 'start_time' => '09:00', 'end_time' => '18:00'],
                4 => ['is_available' => '1', 'start_time' => '09:00', 'end_time' => '18:00'],
                5 => ['is_available' => '1', 'start_time' => '09:00', 'end_time' => '18:00'],
                6 => ['is_available' => '1', 'start_time' => '09:00', 'end_time' => '14:00'],
                7 => ['is_available' => '0', 'start_time' => '', 'end_time' => ''],
            ],
        ];
    }

    private function createSchedule(Machine $machine, int $day, string $start, string $end, bool $active): MachineWeeklySchedule
    {
        $schedule = $machine->weeklySchedules()->make();
        $schedule->day_of_week = $day;
        $schedule->forceFill([
            'start_time' => $start,
            'end_time' => $end,
            'is_active' => $active,
        ]);
        $schedule->save();

        return $schedule;
    }
}
