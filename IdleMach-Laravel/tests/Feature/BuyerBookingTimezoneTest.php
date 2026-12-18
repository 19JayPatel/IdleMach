<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Company;
use App\Models\Machine;
use App\Models\MachineAvailabilityException;
use App\Models\MachineReservedPeriod;
use App\Models\User;
use App\Support\BookingTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GuardsMysqlSafety;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class BuyerBookingTimezoneTest extends TestCase
{
    use GuardsMysqlSafety;
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->guardMysqlSafetyBeforeRefreshingDatabase();
    }

    protected function setUp(): void
    {
        parent::setUp();
        // 18:30 UTC is already 00:00 on the next business day in Asia/Kolkata.
        Carbon::setTestNow('2026-12-17 18:30:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeBuyer(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_BUYER,
            'status' => 'active',
        ]);
    }

    private function makeBookableMachine(array $days = [5], string $start = '00:00:00', string $end = '02:00:00'): Machine
    {
        $owner = User::factory()->create([
            'role' => User::ROLE_OWNER,
            'status' => 'active',
        ]);
        $company = Company::factory()->create(['user_id' => $owner->id]);
        $machine = Machine::factory()->create([
            'company_id' => $company->id,
            'approval_status' => Machine::APPROVAL_APPROVED,
            'operational_status' => Machine::OPERATION_ACTIVE,
            'hourly_rate' => 500.00,
        ]);

        foreach ($days as $day) {
            $machine->weeklySchedules()->create([
                'machine_id' => $machine->id,
                'day_of_week' => $day,
                'is_active' => true,
                'start_time' => $start,
                'end_time' => $end,
            ]);
        }

        return $machine;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'required_date' => '2026-12-18',
            'start_time' => '00:30',
            'end_time' => '01:00',
            'work_description' => 'Overnight sample run.',
        ], $overrides);
    }

    private function createBooking(Machine $machine, array $overrides = []): Booking
    {
        $buyer = $this->makeBuyer();
        $booking = new Booking();
        foreach (array_merge([
            'machine_id' => $machine->id,
            'buyer_id' => $buyer->id,
            'booking_number' => 'BK-IST-'.Str::random(6),
            'required_date' => '2026-12-18',
            'start_time' => '00:30:00',
            'end_time' => '01:00:00',
            'required_hours' => 0.5,
            'work_description' => 'Existing',
            'hourly_rate' => 500,
            'total_amount' => 250,
            'status' => 'pending',
        ], $overrides) as $key => $value) {
            $booking->{$key} = $value;
        }
        $booking->save();

        return $booking;
    }

    public function test_application_timezone_stays_utc_while_booking_timezone_is_business_local(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('Asia/Kolkata', BookingTime::timezone());
        $this->assertSame('2026-12-17', now()->toDateString());
        $this->assertSame('2026-12-18', BookingTime::todayString());
    }

    public function test_utc_and_ist_date_boundaries_are_handled_consistently(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine();

        // 2026-12-17 is already in the IST past at this instant.
        $pastDate = $this->from(route('machines.show', $machine))
            ->actingAs($buyer)
            ->post(route('buyer.machines.bookings.store', $machine), $this->payload([
                'required_date' => '2026-12-17',
            ]));
        $pastDate->assertSessionHasErrors('required_date');

        $pastCheck = $this->actingAs($buyer)->postJson(
            route('buyer.machines.availability-check', $machine),
            ['required_date' => '2026-12-17', 'start_time' => '00:30', 'end_time' => '01:00']
        );
        $pastCheck->assertStatus(422)->assertJsonValidationErrors('required_date');

        // 2026-12-18 is the IST business date even though UTC is still the 17th.
        $future = $this->actingAs($buyer)->post(
            route('buyer.machines.bookings.store', $machine),
            $this->payload()
        );
        $future->assertRedirect();
        $booking = Booking::firstOrFail();
        $this->assertSame($machine->id, $booking->machine_id);
        $this->assertSame($buyer->id, $booking->buyer_id);
        $this->assertSame('2026-12-18', $booking->required_date->toDateString());
        $this->assertSame('00:30:00', $booking->start_time);
    }

    public function test_midnight_ist_boundary_and_past_future_start_times(): void
    {
        // Half a second after IST midnight: 00:00 is past, 00:30 is future.
        Carbon::setTestNow('2026-12-17 18:30:30');
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine();

        $past = $this->from(route('machines.show', $machine))
            ->actingAs($buyer)
            ->post(route('buyer.machines.bookings.store', $machine), $this->payload([
                'start_time' => '00:00',
                'end_time' => '01:00',
            ]));
        $past->assertSessionHasErrors('start_time');

        $this->assertTrue(BookingTime::isPastStart('2026-12-18', '00:00'));
        $future = $this->actingAs($buyer)->post(
            route('buyer.machines.bookings.store', $machine),
            $this->payload(['start_time' => '00:30', 'end_time' => '01:00'])
        );
        $future->assertRedirect();
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_weekly_schedule_uses_ist_calendar_day(): void
    {
        $buyer = $this->makeBuyer();
        $fridayMachine = $this->makeBookableMachine([5]);
        $saturdayMachine = $this->makeBookableMachine([6]);

        $this->actingAs($buyer)->post(
            route('buyer.machines.bookings.store', $fridayMachine),
            $this->payload()
        )->assertRedirect();

        $this->from(route('machines.show', $saturdayMachine))
            ->actingAs($buyer)
            ->post(route('buyer.machines.bookings.store', $saturdayMachine), $this->payload())
            ->assertSessionHasErrors('start_time');

        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_availability_exception_matches_ist_business_date(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine();

        $machine->availabilityExceptions()->create([
            'machine_id' => $machine->id,
            'exception_date' => '2026-12-18',
            'exception_type' => MachineAvailabilityException::TYPE_UNAVAILABLE_PERIOD,
            'start_time' => '00:15:00',
            'end_time' => '00:45:00',
            'reason' => 'Maintenance',
        ]);

        $this->from(route('machines.show', $machine))
            ->actingAs($buyer)
            ->post(route('buyer.machines.bookings.store', $machine), $this->payload())
            ->assertSessionHasErrors('start_time');

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_reserved_period_matches_ist_business_date(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine();

        $machine->reservedPeriods()->create([
            'machine_id' => $machine->id,
            'reserved_date' => '2026-12-18',
            'start_time' => '00:15:00',
            'end_time' => '00:45:00',
            'reason' => 'Maintenance',
            'status' => MachineReservedPeriod::STATUS_ACTIVE,
        ]);

        $this->from(route('machines.show', $machine))
            ->actingAs($buyer)
            ->post(route('buyer.machines.bookings.store', $machine), $this->payload())
            ->assertSessionHasErrors('start_time');

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_availability_check_and_final_submission_agree_at_ist_boundary(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine();

        $check = $this->actingAs($buyer)->postJson(
            route('buyer.machines.availability-check', $machine),
            ['required_date' => '2026-12-18', 'start_time' => '00:30', 'end_time' => '01:00']
        );
        $check->assertOk()->assertJson([
            'available' => true,
            'duration_hours' => 0.5,
            'hourly_rate' => '500.00',
            'total_amount' => '250.00',
        ]);

        // A conflicting booking created after the check must still block final submission.
        $this->createBooking($machine);

        $this->from(route('machines.show', $machine))
            ->actingAs($buyer)
            ->post(route('buyer.machines.bookings.store', $machine), $this->payload())
            ->assertSessionHasErrors('start_time');

        $this->assertDatabaseCount('bookings', 1);
    }
}
