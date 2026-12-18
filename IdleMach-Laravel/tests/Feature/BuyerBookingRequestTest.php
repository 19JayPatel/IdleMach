<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Company;
use App\Models\Machine;
use App\Models\MachineReservedPeriod;
use App\Models\MachineWeeklySchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GuardsMysqlSafety;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class BuyerBookingRequestTest extends TestCase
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
        Carbon::setTestNow('2026-12-17 09:00:00');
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

    private function makeOwner(bool $active = true): User
    {
        return User::factory()->create([
            'role' => User::ROLE_OWNER,
            'status' => $active ? 'active' : 'blocked',
        ]);
    }

    private function makeBookableMachine(?User $owner = null, array $machineOverrides = []): Machine
    {
        $owner = $owner ?? $this->makeOwner();
        $company = Company::factory()->create(['user_id' => $owner->id]);

        $machine = Machine::factory()->create(array_merge([
            'company_id' => $company->id,
            'approval_status' => Machine::APPROVAL_APPROVED,
            'operational_status' => Machine::OPERATION_ACTIVE,
            'hourly_rate' => 500.00,
        ], $machineOverrides));

        foreach ([1, 2, 3, 4, 5] as $day) {
            $machine->weeklySchedules()->create([
                'machine_id' => $machine->id,
                'day_of_week' => $day,
                'is_active' => true,
                'start_time' => '09:00:00',
                'end_time' => '18:00:00',
            ]);
        }

        return $machine;
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'required_date' => '2026-12-18',
            'start_time' => '10:00',
            'end_time' => '12:00',
            'work_description' => 'CNC cutting for sample parts.',
            'material' => 'Aluminum',
            'quantity' => 10,
            'special_requirements' => 'Handle with care.',
        ], $overrides);
    }

    private function createBooking(array $attrs): Booking
    {
        $booking = new Booking();
        foreach ($attrs as $key => $value) {
            $booking->{$key} = $value;
        }
        $booking->save();

        return $booking;
    }

    public function test_guest_cannot_submit_booking_request(): void
    {
        $machine = $this->makeBookableMachine();

        $response = $this->post(route('buyer.machines.bookings.store', $machine), $this->validPayload());

        $response->assertRedirect(route('login'));
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_owner_cannot_submit_booking_request(): void
    {
        $owner = $this->makeOwner();
        $machine = $this->makeBookableMachine();

        $response = $this->actingAs($owner)->post(route('buyer.machines.bookings.store', $machine), $this->validPayload());

        $response->assertForbidden();
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_admin_cannot_submit_booking_request(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $machine = $this->makeBookableMachine();

        $response = $this->actingAs($admin)->post(route('buyer.machines.bookings.store', $machine), $this->validPayload());

        $response->assertForbidden();
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_buyer_can_view_booking_form_on_bookable_machine_details(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine();

        $response = $this->actingAs($buyer)->get(route('machines.show', $machine));

        $response->assertOk();
        $response->assertSee('Submit booking request');
        $response->assertSee('name="work_description"', false);
    }

    public function test_buyer_can_submit_valid_booking_request_and_server_calculates_pricing(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine(null, ['hourly_rate' => 750.50]);

        $payload = $this->validPayload([
            'start_time' => '10:00',
            'end_time' => '12:30',
            'hourly_rate' => 1,
            'total_amount' => 1,
            'status' => 'confirmed',
            'buyer_id' => 9999,
            'machine_id' => 9999,
            'booking_number' => 'FAKE',
        ]);

        $response = $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $payload);

        $response->assertRedirect();
        $this->assertDatabaseCount('bookings', 1);

        $booking = Booking::first();
        $this->assertSame($buyer->id, $booking->buyer_id);
        $this->assertSame($machine->id, $booking->machine_id);
        $this->assertSame('pending', $booking->status);
        $this->assertSame('2026-12-18', $booking->required_date->toDateString());
        $this->assertSame('10:00:00', $booking->start_time);
        $this->assertSame('12:30:00', $booking->end_time);
        $this->assertEquals(2.50, (float) $booking->required_hours);
        $this->assertEquals(750.50, (float) $booking->hourly_rate);
        $this->assertEquals(1876.25, (float) $booking->total_amount);
        $this->assertNotSame('FAKE', $booking->booking_number);
        $this->assertStringStartsWith('BK-', $booking->booking_number);
    }

    public function test_booking_request_rejects_past_date_and_past_start_time(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine();

        $response = $this->from(route('machines.show', $machine))->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->validPayload([
            'required_date' => '2026-12-16',
        ]));
        $response->assertRedirect(route('machines.show', $machine));
        $response->assertSessionHasErrors('required_date');
        $this->assertDatabaseCount('bookings', 0);

        $response2 = $this->from(route('machines.show', $machine))->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->validPayload([
            'required_date' => '2026-12-17',
            'start_time' => '08:00',
            'end_time' => '10:00',
        ]));
        $response2->assertRedirect(route('machines.show', $machine));
        $response2->assertSessionHasErrors('start_time');
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_booking_request_rejects_end_time_before_start_time(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine();

        $response = $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->validPayload([
            'start_time' => '12:00',
            'end_time' => '11:00',
        ]));

        $response->assertSessionHasErrors('end_time');
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_booking_request_rejects_slot_outside_schedule(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine();

        $response = $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->validPayload([
            'start_time' => '07:00',
            'end_time' => '08:00',
        ]));

        $response->assertSessionHasErrors();
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_booking_request_rejects_conflict_with_binding_booking_but_allows_after_cancelled(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine();

        $this->createBooking([
            'machine_id' => $machine->id,
            'buyer_id' => User::factory()->create(['role' => User::ROLE_BUYER, 'status' => 'active'])->id,
            'booking_number' => 'BK-EXIST-1',
            'required_date' => '2026-12-18',
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'required_hours' => 2,
            'work_description' => 'Existing',
            'hourly_rate' => 500,
            'total_amount' => 1000,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->validPayload());
        $response->assertSessionHasErrors();
        $this->assertDatabaseCount('bookings', 1);

        Booking::query()->where('booking_number', 'BK-EXIST-1')->update(['status' => 'cancelled']);

        $response2 = $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->validPayload());
        $response2->assertRedirect();
        $this->assertDatabaseCount('bookings', 2);
        $this->assertSame('pending', Booking::query()->where('booking_number', '!=', 'BK-EXIST-1')->first()->status);
    }

    public function test_booking_request_rejects_conflict_with_reserved_period(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine();

                $period = new MachineReservedPeriod();
        $period->machine_id = $machine->id;
        $period->reserved_date = '2026-12-18';
        $period->start_time = '10:00:00';
        $period->end_time = '11:00:00';
        $period->reason = 'Maintenance';
        $period->status = 'active';
        $period->save();

        $response = $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->validPayload([
            'start_time' => '10:30',
            'end_time' => '11:30',
        ]));

        $response->assertSessionHasErrors();
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_booking_request_rejected_for_unapproved_or_inactive_machine_or_blocked_owner(): void
    {
        $buyer = $this->makeBuyer();

        $pendingMachine = $this->makeBookableMachine(null, ['approval_status' => Machine::APPROVAL_PENDING]);
        $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $pendingMachine), $this->validPayload())->assertSessionHasErrors();

        $maintenanceMachine = $this->makeBookableMachine(null, ['operational_status' => Machine::OPERATION_INACTIVE]);
        $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $maintenanceMachine), $this->validPayload())->assertSessionHasErrors();

        $blockedOwner = $this->makeOwner(false);
        $blockedOwnerMachine = $this->makeBookableMachine($blockedOwner);
        $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $blockedOwnerMachine), $this->validPayload())->assertSessionHasErrors();

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_buyer_can_view_own_bookings_and_not_others(): void
    {
        $buyer = $this->makeBuyer();
        $otherBuyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine();

        $booking = $this->createBooking([
            'machine_id' => $machine->id,
            'buyer_id' => $buyer->id,
            'booking_number' => 'BK-OWN-1',
            'required_date' => '2026-12-18',
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'required_hours' => 2,
            'work_description' => 'Test',
            'hourly_rate' => 500,
            'total_amount' => 1000,
            'status' => 'pending',
        ]);

        $this->actingAs($buyer)->get(route('buyer.booking-requests'))->assertOk()->assertSee('BK-OWN-1');
        $this->actingAs($buyer)->get(route('buyer.booking-requests.show', $booking))->assertOk()->assertSee('BK-OWN-1');

        $this->actingAs($otherBuyer)->get(route('buyer.booking-requests'))->assertOk()->assertDontSee('BK-OWN-1');
        $this->actingAs($otherBuyer)->get(route('buyer.booking-requests.show', $booking))->assertForbidden();
    }

    public function test_availability_check_endpoint_returns_availability_and_estimate(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine(null, ['hourly_rate' => 1000]);

        $response = $this->actingAs($buyer)->postJson(route('buyer.machines.availability-check', $machine), [
            'required_date' => '2026-12-18',
            'start_time' => '10:00',
            'end_time' => '11:30',
        ]);

        $response->assertOk();
        $response->assertJson([
            'available' => true,
            'duration_hours' => 1.5,
            'hourly_rate' => '1000.00',
            'total_amount' => '1500.00',
        ]);
    }
}
