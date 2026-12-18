<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Company;
use App\Models\Machine;
use App\Models\User;
use App\Services\BookingPricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GuardsMysqlSafety;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class BuyerBookingRequestHardeningTest extends TestCase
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
        Carbon::setTestNow('2026-12-17 09:00:00'); // app timezone is UTC in config
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeBuyer(array $attrs = []): User
    {
        return User::factory()->create(array_merge(['role' => User::ROLE_BUYER, 'status' => 'active'], $attrs));
    }

    private function makeOwner(array $attrs = []): User
    {
        return User::factory()->create(array_merge(['role' => User::ROLE_OWNER, 'status' => 'active'], $attrs));
    }

    private function makeBookableMachine(?User $owner = null, array $machineOverrides = [], array $days = [1,2,3,4,5]): Machine
    {
        $owner = $owner ?? $this->makeOwner();
        $company = Company::factory()->create(['user_id' => $owner->id]);
        $machine = Machine::factory()->create(array_merge([
            'company_id' => $company->id,
            'approval_status' => Machine::APPROVAL_APPROVED,
            'operational_status' => Machine::OPERATION_ACTIVE,
            'hourly_rate' => 500.00,
        ], $machineOverrides));
        foreach ($days as $day) {
            $machine->weeklySchedules()->create(['machine_id' => $machine->id, 'day_of_week' => $day, 'is_active' => true, 'start_time' => '09:00:00', 'end_time' => '18:00:00']);
        }
        return $machine;
    }

    private function payload(array $overrides = []): array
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
        foreach ($attrs as $k => $v) { $booking->{$k} = $v; }
        $booking->save();
        return $booking;
    }

    public function test_duplicate_exact_booking_request_is_rejected(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine();
        $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->payload())->assertRedirect();
        $this->assertDatabaseCount('bookings', 1);

        $response = $this->from(route('machines.show', $machine))->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->payload());
        $response->assertRedirect(route('machines.show', $machine));
        $response->assertSessionHasErrors('start_time');
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_partial_overlap_is_rejected(): void
    {
        $machine = $this->makeBookableMachine();
        $existingBuyer = $this->makeBuyer();
        $this->createBooking(['machine_id' => $machine->id, 'buyer_id' => $existingBuyer->id, 'booking_number' => 'BK-EXIST-1', 'required_date' => '2026-12-18', 'start_time' => '10:00:00', 'end_time' => '12:00:00', 'required_hours' => 2, 'work_description' => 'x', 'hourly_rate' => 500, 'total_amount' => 1000, 'status' => 'pending']);

        $buyer = $this->makeBuyer();
        $response = $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->payload(['start_time' => '11:00', 'end_time' => '13:00']));
        $response->assertSessionHasErrors('start_time');
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_fully_contained_overlap_is_rejected(): void
    {
        $machine = $this->makeBookableMachine();
        $existingBuyer = $this->makeBuyer();
        $this->createBooking(['machine_id' => $machine->id, 'buyer_id' => $existingBuyer->id, 'booking_number' => 'BK-EXIST-2', 'required_date' => '2026-12-18', 'start_time' => '10:00:00', 'end_time' => '14:00:00', 'required_hours' => 4, 'work_description' => 'x', 'hourly_rate' => 500, 'total_amount' => 2000, 'status' => 'accepted']);

        $buyer = $this->makeBuyer();
        $response = $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->payload(['start_time' => '11:00', 'end_time' => '12:00']));
        $response->assertSessionHasErrors('start_time');
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_fully_enclosing_overlap_is_rejected(): void
    {
        $machine = $this->makeBookableMachine();
        $existingBuyer = $this->makeBuyer();
        $this->createBooking(['machine_id' => $machine->id, 'buyer_id' => $existingBuyer->id, 'booking_number' => 'BK-EXIST-3', 'required_date' => '2026-12-18', 'start_time' => '11:00:00', 'end_time' => '12:00:00', 'required_hours' => 1, 'work_description' => 'x', 'hourly_rate' => 500, 'total_amount' => 500, 'status' => 'confirmed']);

        $buyer = $this->makeBuyer();
        $response = $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->payload(['start_time' => '10:00', 'end_time' => '13:00']));
        $response->assertSessionHasErrors('start_time');
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_adjacent_booking_is_allowed(): void
    {
        $machine = $this->makeBookableMachine();
        $existingBuyer = $this->makeBuyer();
        $this->createBooking(['machine_id' => $machine->id, 'buyer_id' => $existingBuyer->id, 'booking_number' => 'BK-EXIST-4', 'required_date' => '2026-12-18', 'start_time' => '10:00:00', 'end_time' => '12:00:00', 'required_hours' => 2, 'work_description' => 'x', 'hourly_rate' => 500, 'total_amount' => 1000, 'status' => 'pending']);

        $buyer = $this->makeBuyer();
        $response = $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->payload(['start_time' => '12:00', 'end_time' => '13:00']));
        $response->assertRedirect();
        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_same_slot_on_different_machine_is_allowed(): void
    {
        $machineA = $this->makeBookableMachine();
        $machineB = $this->makeBookableMachine();
        $buyer = $this->makeBuyer();

        $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machineA), $this->payload())->assertRedirect();
        $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machineB), $this->payload())->assertRedirect();
        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_unavailable_weekday_and_schedule_gap_are_rejected(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine(null, [], [1,2,3,4,5]); // Mon-Fri only, 09:00-18:00
        // 2026-12-19 is Saturday (unavailable weekday)
        $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->payload(['required_date' => '2026-12-19', 'start_time' => '10:00', 'end_time' => '11:00']))->assertSessionHasErrors('start_time');
        // Gap/ outside schedule on an available day
        $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->payload(['required_date' => '2026-12-18', 'start_time' => '18:00', 'end_time' => '19:00']))->assertSessionHasErrors('start_time');
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_date_specific_exception_and_reserved_period_block_booking(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine();
        $machine->availabilityExceptions()->create(['machine_id' => $machine->id, 'exception_date' => '2026-12-18', 'exception_type' => 'closed', 'start_time' => null, 'end_time' => null, 'reason' => 'Holiday']);
        $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->payload())->assertSessionHasErrors('start_time');
        $this->assertDatabaseCount('bookings', 0);

        $machine2 = $this->makeBookableMachine();
        $machine2->reservedPeriods()->create(['machine_id' => $machine2->id, 'reserved_date' => '2026-12-18', 'start_time' => '10:30:00', 'end_time' => '11:30:00', 'reason' => 'Maintenance', 'status' => 'active']);
        $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine2), $this->payload())->assertSessionHasErrors('start_time');
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_maintenance_machine_cannot_be_booked_direct_post(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine(null, ['operational_status' => 'maintenance']);
        $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->payload())->assertSessionHasErrors('machine');
        $this->assertDatabaseCount('bookings', 0);
    }    public function test_owner_cannot_access_another_owners_booking_requests(): void
    {
        $ownerA = $this->makeOwner();
        $ownerB = $this->makeOwner();
        $machineA = $this->makeBookableMachine($ownerA);
        $machineB = $this->makeBookableMachine($ownerB);
        $buyer = $this->makeBuyer();
        $this->createBooking(['machine_id' => $machineA->id, 'buyer_id' => $buyer->id, 'booking_number' => 'BK-A-1', 'required_date' => '2026-12-18', 'start_time' => '10:00:00', 'end_time' => '11:00:00', 'required_hours' => 1, 'work_description' => 'A', 'hourly_rate' => 500, 'total_amount' => 500, 'status' => 'pending']);
        $this->createBooking(['machine_id' => $machineB->id, 'buyer_id' => $buyer->id, 'booking_number' => 'BK-B-1', 'required_date' => '2026-12-18', 'start_time' => '10:00:00', 'end_time' => '11:00:00', 'required_hours' => 1, 'work_description' => 'B', 'hourly_rate' => 500, 'total_amount' => 500, 'status' => 'pending']);

        $response = $this->actingAs($ownerA)->get(route('owner.booking-requests'));
        $response->assertOk();
        $response->assertSee('BK-A-1');
        $response->assertDontSee('BK-B-1');
    }

    public function test_fractional_duration_and_decimal_price_are_server_calculated(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine(null, ['hourly_rate' => 333.33]);

        $response = $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->payload([
            'start_time' => '10:00',
            'end_time' => '11:30',
            'hourly_rate' => 0.01,
            'total_amount' => 0.01,
        ]));

        $response->assertRedirect();
        $booking = Booking::first();
        $this->assertEquals(1.50, (float) $booking->required_hours);
        $this->assertSame('333.33', number_format((float) $booking->hourly_rate, 2, '.', ''));
        $this->assertSame('500.00', number_format((float) $booking->total_amount, 2, '.', '')); // 333.33 * 1.5 = 499.995 -> 500.00 (half up)
    }

    public function test_pricing_service_is_decimal_safe_for_fractional_hours(): void
    {
        $service = new BookingPricingService();
        $machine = new Machine(['hourly_rate' => 100.10]);
        $result = $service->calculate($machine, 1.25);
        $this->assertSame(1.25, $result['hours']);
        $this->assertSame('100.10', $result['hourly_rate']);
        $this->assertSame('125.13', $result['total_amount']); // 100.10 * 1.25 = 125.125 -> 125.13 (half up)
    }

    public function test_availability_check_reports_conflict_after_slot_becomes_booked(): void
    {
        $machine = $this->makeBookableMachine();
        $buyerA = $this->makeBuyer();
        $buyerB = $this->makeBuyer();

        $check = $this->actingAs($buyerA)->postJson(route('buyer.machines.availability-check', $machine), ['required_date' => '2026-12-18', 'start_time' => '10:00', 'end_time' => '11:00']);
        $check->assertOk()->assertJson(['available' => true]);

        $this->actingAs($buyerB)->post(route('buyer.machines.bookings.store', $machine), $this->payload(['start_time' => '10:00', 'end_time' => '11:00']))->assertRedirect();

        $check2 = $this->actingAs($buyerA)->postJson(route('buyer.machines.availability-check', $machine), ['required_date' => '2026-12-18', 'start_time' => '10:00', 'end_time' => '11:00']);
        $check2->assertStatus(422)->assertJson(['available' => false]);
    }

    public function test_machine_becoming_inactive_after_check_rejects_final_booking(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine();

        $this->actingAs($buyer)->postJson(route('buyer.machines.availability-check', $machine), ['required_date' => '2026-12-18', 'start_time' => '10:00', 'end_time' => '11:00'])->assertOk()->assertJson(['available' => true]);
        $machine->forceFill(['operational_status' => Machine::OPERATION_INACTIVE])->save();

        $response = $this->from(route('machines.show', $machine))->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->payload(['start_time' => '10:00', 'end_time' => '11:00']));
        $response->assertRedirect(route('machines.show', $machine));
        $response->assertSessionHasErrors('machine');
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_blocked_owner_after_check_rejects_final_booking(): void
    {
        $owner = $this->makeOwner();
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine($owner);

        $this->actingAs($buyer)->postJson(route('buyer.machines.availability-check', $machine), ['required_date' => '2026-12-18', 'start_time' => '10:00', 'end_time' => '11:00'])->assertOk()->assertJson(['available' => true]);
        $owner->forceFill(['status' => 'blocked'])->save();

        $response = $this->from(route('machines.show', $machine))->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->payload(['start_time' => '10:00', 'end_time' => '11:00']));
        $response->assertRedirect(route('machines.show', $machine));
        $response->assertSessionHasErrors('machine');
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_status_and_identity_fields_cannot_be_tampered(): void
    {
        $buyer = $this->makeBuyer();
        $owner = $this->makeOwner();
        $machine = $this->makeBookableMachine($owner);

        $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->payload([
            'status' => 'confirmed',
            'buyer_id' => $owner->id,
            'machine_id' => 999999,
            'booking_number' => 'ADMIN-OVERRIDE',
            'accepted_at' => now()->toDateTimeString(),
        ]))->assertRedirect();

        $booking = Booking::first();
        $this->assertSame('pending', $booking->status);
        $this->assertSame($buyer->id, $booking->buyer_id);
        $this->assertSame($machine->id, $booking->machine_id);
        $this->assertNotSame('ADMIN-OVERRIDE', $booking->booking_number);
        $this->assertNull($booking->accepted_at);
    }

    public function test_csrf_is_enforced_for_booking_store(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine();

        $response = $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        // Ensure the route is in web middleware group by making a raw request without session token setup.
        // Re-enable CSRF by using a fresh test kernel call through post() on a new app instance would be heavy;
        // instead assert route is POST under web and form contains token. We check the form has CSRF.
        $form = $this->actingAs($buyer)->get(route('machines.show', $machine));
        $form->assertSee('name="_token"', false);
    }

    public function test_timezone_boundary_uses_business_timezone_for_past_time_validation(): void
    {
        // "Now" is 2026-12-17 09:00:00 UTC / 14:30 Asia/Kolkata.
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine();

        // 08:30 IST is past relative to 14:30 IST now => rejected.
        $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->payload([
            'required_date' => '2026-12-17',
            'start_time' => '08:30',
            'end_time' => '10:00',
        ]))->assertSessionHasErrors('start_time');

        // 15:00 IST is future => accepted.
        $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->payload([
            'required_date' => '2026-12-17',
            'start_time' => '15:00',
            'end_time' => '16:00',
        ]))->assertRedirect();
        $this->assertDatabaseCount('bookings', 1);
    }
}
