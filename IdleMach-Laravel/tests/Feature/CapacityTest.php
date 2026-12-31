<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Machine;
use App\Models\MachineAvailabilityException;
use App\Services\BookingAvailabilityService;
use App\Support\BookingTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\GuardsMysqlSafety;
use Tests\TestCase;

class CapacityTest extends TestCase
{
    use GuardsMysqlSafety;
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->guardMysqlSafetyBeforeRefreshingDatabase();
    }

    public function test_capacity_queries_do_not_scale_with_machine_count(): void
    {
        $machine = Machine::factory()->active()->approved()->create();
        $this->actingAs($machine->company->user);
        $queries = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('owner.dashboard'))->assertOk()->assertSee('No scheduled hours');

            return count(DB::getQueryLog());
        };
        $queries();
        $single = $queries();
        Machine::factory()->count(8)->active()->approved()->create(['company_id' => $machine->company_id]);
        $this->assertSame($single, $queries());
    }

    public function test_overlapping_downtime_and_clipped_bookings(): void
    {
        $machine = Machine::factory()->approved()->active()->create();
        $week = BookingTime::today()->startOfWeek(1);
        $machine->weeklySchedules()->create(['day_of_week' => 1, 'is_active' => true, 'start_time' => '09:00', 'end_time' => '17:00']);
        $machine->availabilityExceptions()->create(['exception_date' => $week->toDateString(), 'exception_type' => 'unavailable_period', 'start_time' => '10:00', 'end_time' => '12:00']);
        $machine->reservedPeriods()->create(['reserved_date' => $week->toDateString(), 'start_time' => '11:00', 'end_time' => '13:00']);
        $machine->setRelation('bookings', collect([new Booking(['required_date' => $week->toDateString(), 'start_time' => '15:00', 'end_time' => '18:00'])]));
        $machine->bookings->first()->status = 'confirmed';
        $row = app(BookingAvailabilityService::class)->weeklyCapacity($machine, $week);
        $this->assertEquals([28800, 10800, 7200, 10800], array_values($row));
        $this->actingAs($machine->company->user)->get('/owner/dashboard')->assertOk()->assertSee($machine->name);
    }

    public function test_weekly_capacity_combines_exceptions_reserved_periods_and_binding_bookings(): void
    {
        $machine = Machine::factory()->approved()->active()->create();
        $week = BookingTime::today()->startOfWeek(1);
        $mon = $week->toDateString();
        $tue = $week->addDay()->toDateString();
        $wed = $week->addDays(2)->toDateString();
        $thu = $week->addDays(3)->toDateString();

        foreach ([1, 2, 3, 4] as $day) {
            $machine->weeklySchedules()->create(['day_of_week' => $day, 'is_active' => true, 'start_time' => '09:00', 'end_time' => '17:00']);
        }
        $machine->availabilityExceptions()->create(['exception_date' => $mon, 'exception_type' => MachineAvailabilityException::TYPE_REPLACE_HOURS, 'start_time' => '10:00', 'end_time' => '14:00']);
        $machine->availabilityExceptions()->create(['exception_date' => $tue, 'exception_type' => MachineAvailabilityException::TYPE_CLOSED]);
        $machine->availabilityExceptions()->create(['exception_date' => $wed, 'exception_type' => MachineAvailabilityException::TYPE_ADDITIONAL_HOURS, 'start_time' => '18:00', 'end_time' => '20:00']);
        $machine->availabilityExceptions()->create(['exception_date' => $thu, 'exception_type' => MachineAvailabilityException::TYPE_UNAVAILABLE_PERIOD, 'start_time' => '10:00', 'end_time' => '12:00']);
        $inactivePeriod = $machine->reservedPeriods()->create(['reserved_date' => $mon, 'start_time' => '11:00', 'end_time' => '12:00']);
        $inactivePeriod->forceFill(['status' => 'inactive'])->save();
        $machine->reservedPeriods()->create(['reserved_date' => $thu, 'start_time' => '12:00', 'end_time' => '13:00']);

        $machine->setRelation('bookings', collect([
            (new Booking(['required_date' => $mon, 'start_time' => '09:00', 'end_time' => '12:00']))->forceFill(['status' => Booking::STATUS_CONFIRMED]),
            (new Booking(['required_date' => $mon, 'start_time' => '10:00', 'end_time' => '11:00']))->forceFill(['status' => Booking::STATUS_CONFIRMED]),
            (new Booking(['required_date' => $mon, 'start_time' => '13:00', 'end_time' => '14:00']))->forceFill(['status' => Booking::STATUS_EXPIRED]),
        ]));
        $capacity = app(BookingAvailabilityService::class)->weeklyCapacity($machine, $week);
        $this->assertEquals([108000, 39600, 7200, 61200], array_values($capacity));

        // Another owner's schedule and bookings must not affect this owner's totals.
        $other = Machine::factory()->approved()->active()->create();
        $other->weeklySchedules()->create(['day_of_week' => 1, 'is_active' => true, 'start_time' => '00:00', 'end_time' => '23:59']);

        $this->actingAs($machine->company->user)->get(route('owner.dashboard'))
            ->assertOk()
            ->assertSee('19 hrs 0 mins/week')
            ->assertSee('<td>30</td>', false)
            ->assertSee('<td>11</td>', false)
            ->assertSee('<td>19</td>', false)
            ->assertSee('0%')
            ->assertDontSee($other->name);
    }
}
