<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Company;
use App\Models\Machine;
use App\Models\User;
use App\Services\BookingAvailabilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Concerns\GuardsMysqlSafety;
use Tests\TestCase;

class BookingWorkflowTest extends TestCase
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
        Carbon::setTestNow('2026-12-18 04:00:00'); // 09:30 IST
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeBuyer(array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'role' => User::ROLE_BUYER,
            'status' => 'active',
        ], $attrs));
    }

    private function makeOwner(array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'role' => User::ROLE_OWNER,
            'status' => 'active',
        ], $attrs));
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

        foreach ([1, 2, 3, 4, 5, 6, 7] as $day) {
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

    private function createBooking(array $attrs): Booking
    {
        $booking = new Booking;
        foreach ($attrs as $key => $value) {
            $booking->{$key} = $value;
        }
        $booking->save();

        return $booking;
    }

    private function pendingBooking(Machine $machine, User $buyer, array $overrides = []): Booking
    {
        return $this->createBooking(array_merge([
            'machine_id' => $machine->id,
            'buyer_id' => $buyer->id,
            'booking_number' => 'BK-TEST-'.uniqid(),
            'required_date' => '2026-12-18',
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'required_hours' => 2.00,
            'work_description' => 'Test work',
            'hourly_rate' => 500.00,
            'total_amount' => 1000.00,
            'status' => Booking::STATUS_PENDING,
        ], $overrides));
    }

    public function test_expiration_releases_only_overdue_pending_capacity(): void
    {
        $machine = $this->makeBookableMachine($owner = $this->makeOwner());
        $buyer = $this->makeBuyer();
        $old = $this->pendingBooking($machine, $buyer, ['created_at' => now()->subHours(25)]);
        $young = $this->pendingBooking($machine, $buyer, ['created_at' => now()->subMinutes(1439), 'required_date' => '2026-12-19']);
        $others = [];
        foreach (['confirmed', 'completed', 'rejected', 'cancelled'] as $status) {
            $others[$status] = $this->pendingBooking($machine, $buyer, ['status' => $status, 'created_at' => now()->subDays(2), 'required_date' => '2026-12-20']);
        }
        $free = fn () => app(BookingAvailabilityService::class)
            ->validateWindow($machine->fresh(), '2026-12-18', '10:00', '12:00')['ok'];
        $this->assertFalse($free());
        $this->artisan('bookings:expire')->assertSuccessful();
        $this->assertTrue($free());
        $this->assertSame('expired', $old->refresh()->status);
        $this->assertSame('pending', $young->refresh()->status);
        foreach ($others as $status => $booking) {
            $this->assertSame($status, $booking->refresh()->status);
        }
        $this->actingAs($owner)->patch(route('owner.booking-requests.accept', $old))->assertSessionHasErrors('booking');
    }

    public function test_dashboard_recalculates_after_sunday_schedule_changes(): void
    {
        $machine = $this->makeBookableMachine($owner = $this->makeOwner());
        $machine->weeklySchedules()->where('day_of_week', '!=', 7)->delete();
        $this->pendingBooking($machine, $this->makeBuyer(), ['status' => 'confirmed', 'required_date' => '2026-12-20']);
        $dashboard = fn () => $this->actingAs($owner)->get(route('owner.dashboard'))->assertOk();
        $dashboard()->assertSee('14 Dec – 20 Dec 2026 IST')->assertSee('7 hrs 0 mins/week')->assertSee('22.2%');
        $machine->weeklySchedules()->update(['end_time' => '13:00']);
        $dashboard()->assertSee('2 hrs 0 mins/week')->assertSee('50%');
        $machine->availabilityExceptions()->create(['exception_date' => '2026-12-20', 'exception_type' => 'closed']);
        $dashboard()->assertDontSee('aria-label="'.$machine->name.' utilization"', false);
    }

    public function test_reschedule_requires_owner_and_rechecks_capacity(): void
    {
        $machine = $this->makeBookableMachine($owner = $this->makeOwner());
        $booking = $this->pendingBooking($machine, $buyer = $this->makeBuyer(), ['status' => 'confirmed']);
        $data = ['required_date' => '2026-12-19', 'start_time' => '13:00', 'end_time' => '16:00'];
        $url = route('buyer.reschedule', $booking);
        $this->actingAs($this->makeBuyer())->post($url, $data)->assertForbidden();
        $this->actingAs($buyer)->post($url, $data)->assertSessionHasNoErrors();
        $this->post($url, $data)->assertSessionHasErrors('booking');
        $this->assertSame('2026-12-18', $booking->refresh()->required_date->toDateString());
        $decision = route('owner.reschedule', [$booking, $booking->proposal['id']]);
        $this->actingAs($this->makeOwner())->patch($decision, ['decision' => 'accept'])->assertForbidden();
        $this->assertTrue(app(BookingAvailabilityService::class)
            ->validateWindow($machine, '2026-12-19', '13:00', '16:00')['ok']);
        $other = $this->pendingBooking($machine, $buyer, $data);
        $this->actingAs($owner)->patch($decision, ['decision' => 'accept'])->assertSessionHasErrors('booking');
        $this->patch(route('owner.reschedule', [$booking, 'not-a-uuid']), ['decision' => 'reject'])->assertNotFound();
        $this->patch(route('owner.reschedule', [$booking, (string) Str::uuid()]), ['decision' => 'reject'])
            ->assertSessionHasErrors('booking');
        $this->patch($decision, ['decision' => 'reject'])->assertSessionHasNoErrors();
        $other->forceFill(['status' => 'cancelled'])->save();
        $this->actingAs($buyer)->post($url, $data)->assertSessionHasNoErrors();
        $this->actingAs($owner)->patch($decision, ['decision' => 'accept'])->assertSessionHasErrors('booking');
        $this->patch(route('owner.reschedule', [$booking, $booking->refresh()->proposal['id']]), ['decision' => 'accept'])->assertSessionHasNoErrors();
        $this->assertSame('1500.00', $booking->refresh()->total_amount);
        $this->assertSame('2026-12-19', $booking->required_date->toDateString());
        $this->assertSame(['reject', 'accept'], array_column($booking->schedule_history, 'decision'));
        $this->assertSame('2026-12-18', $booking->schedule_history[1]['original']['required_date']);
        $this->assertSame(4, $owner->notifications()->count());
        $this->assertCount(2, $booking->schedule_history);
        $this->assertSame(4, $buyer->notifications()->count());
    }

    public function test_rescheduling_is_closed_at_start_and_for_non_confirmed_statuses(): void
    {
        $machine = $this->makeBookableMachine();
        $buyer = $this->makeBuyer();
        $this->actingAs($buyer);
        $input = ['required_date' => '2026-12-20', 'start_time' => '11:00', 'end_time' => '13:00'];
        foreach (['pending', 'accepted', 'cancelled', 'completed', 'rejected', 'expired', 'in_progress', 'payment_pending'] as $status) {
            $booking = $this->pendingBooking($machine, $buyer, ['status' => $status]);
            $this->post(route('buyer.reschedule', $booking), $input)->assertSessionHasErrors('booking');
            $this->assertNull($booking->refresh()->proposal);
        }
        $booking = $this->pendingBooking($machine, $buyer, ['status' => 'confirmed', 'start_time' => '09:30:00']);
        $this->post(route('buyer.reschedule', $booking), $input)->assertSessionHasErrors('booking');
        $this->assertNull($booking->refresh()->proposal);
    }

    public function test_expiration_boundary_and_idempotence(): void
    {
        $machine = $this->makeBookableMachine($owner = $this->makeOwner());
        $booking = $this->pendingBooking($machine, $buyer = $this->makeBuyer(), ['created_at' => now()->subDay()]);
        $confirmed = $this->pendingBooking($machine, $buyer, ['status' => 'confirmed', 'created_at' => now()->subDays(2)]);
        $this->actingAs($owner)->patch(route('owner.booking-requests.accept', $booking))->assertSessionHasErrors('booking');
        $this->artisan('bookings:expire')->assertSuccessful();
        $this->artisan('bookings:expire')->assertSuccessful();
        $this->assertSame('expired', $booking->refresh()->status);
        $this->assertFalse(Booking::isCapacityBindingStatus($booking->status));
        $this->assertSame('confirmed', $confirmed->refresh()->status);
        $this->assertSame(1, $owner->notifications()->count());
        $this->assertSame(1, $buyer->notifications()->count());
    }

    public function test_owner_can_view_own_booking_details_and_not_others(): void
    {
        $owner = $this->makeOwner();
        $otherOwner = $this->makeOwner();
        $machine = $this->makeBookableMachine($owner);
        $buyer = $this->makeBuyer();
        $booking = $this->pendingBooking($machine, $buyer);

        $this->actingAs($owner)->get(route('owner.booking-requests.show', $booking))
            ->assertOk()
            ->assertSee($booking->booking_number)
            ->assertSee($buyer->name)
            ->assertSee($buyer->email);

        $this->actingAs($otherOwner)->get(route('owner.booking-requests.show', $booking))
            ->assertForbidden();
    }

    public function test_owner_can_accept_pending_booking_and_it_becomes_confirmed_without_payment(): void
    {
        $owner = $this->makeOwner();
        $machine = $this->makeBookableMachine($owner);
        $buyer = $this->makeBuyer();
        $booking = $this->pendingBooking($machine, $buyer);

        $response = $this->actingAs($owner)->patch(route('owner.booking-requests.accept', $booking));

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
        $booking->refresh();

        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->status);
        $this->assertNotNull($booking->accepted_at);
        $this->assertNull($booking->payment_deadline_at);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_owner_cannot_accept_non_pending_booking(): void
    {
        $owner = $this->makeOwner();
        $machine = $this->makeBookableMachine($owner);
        $buyer = $this->makeBuyer();
        $booking = $this->pendingBooking($machine, $buyer, ['status' => Booking::STATUS_CONFIRMED, 'accepted_at' => now()]);

        $response = $this->actingAs($owner)->patch(route('owner.booking-requests.accept', $booking));
        $response->assertSessionHasErrors('booking');
        $booking->refresh();
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->status);
    }

    public function test_owner_can_reject_pending_booking_with_reason_and_capacity_is_released(): void
    {
        $owner = $this->makeOwner();
        $machine = $this->makeBookableMachine($owner);
        $buyer = $this->makeBuyer();
        $booking = $this->pendingBooking($machine, $buyer);

        $response = $this->actingAs($owner)->patch(route('owner.booking-requests.reject', $booking), [
            'rejection_reason' => 'Machine unavailable for this slot.',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
        $booking->refresh();

        $this->assertSame(Booking::STATUS_REJECTED, $booking->status);
        $this->assertSame('Machine unavailable for this slot.', $booking->cancellation_reason);
        $this->assertSame($owner->id, $booking->cancelled_by);
        $this->assertNotNull($booking->cancelled_at);

        // Same slot should now be bookable by another buyer.
        $buyer2 = $this->makeBuyer();
        $this->actingAs($buyer2)->post(route('buyer.machines.bookings.store', $machine), [
            'required_date' => '2026-12-18',
            'start_time' => '10:00',
            'end_time' => '12:00',
            'work_description' => 'Another job',
        ])->assertRedirect();
        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_rejection_requires_reason(): void
    {
        $owner = $this->makeOwner();
        $machine = $this->makeBookableMachine($owner);
        $buyer = $this->makeBuyer();
        $booking = $this->pendingBooking($machine, $buyer);

        $response = $this->from(route('owner.booking-requests.show', $booking))
            ->actingAs($owner)
            ->patch(route('owner.booking-requests.reject', $booking), ['rejection_reason' => '']);

        $response->assertRedirect(route('owner.booking-requests.show', $booking));
        $response->assertSessionHasErrors('rejection_reason');
        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);
    }

    public function test_buyer_can_cancel_own_pending_booking_and_capacity_is_released(): void
    {
        $owner = $this->makeOwner();
        $machine = $this->makeBookableMachine($owner);
        $buyer = $this->makeBuyer();
        $booking = $this->pendingBooking($machine, $buyer);

        $response = $this->actingAs($buyer)->patch(route('buyer.booking-requests.cancel', $booking));
        $response->assertRedirect();
        $booking->refresh();

        $this->assertSame(Booking::STATUS_CANCELLED, $booking->status);
        $this->assertSame($buyer->id, $booking->cancelled_by);

        $buyer2 = $this->makeBuyer();
        $this->actingAs($buyer2)->post(route('buyer.machines.bookings.store', $machine), [
            'required_date' => '2026-12-18',
            'start_time' => '10:00',
            'end_time' => '12:00',
            'work_description' => 'Another job',
        ])->assertRedirect();
        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_buyer_cannot_cancel_non_pending_booking(): void
    {
        $owner = $this->makeOwner();
        $machine = $this->makeBookableMachine($owner);
        $buyer = $this->makeBuyer();
        $booking = $this->pendingBooking($machine, $buyer, ['status' => Booking::STATUS_CONFIRMED, 'accepted_at' => now()]);

        $this->actingAs($buyer)->patch(route('buyer.booking-requests.cancel', $booking))
            ->assertSessionHasErrors('booking');
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status);
    }

    public function test_acceptance_rechecks_availability_and_rejects_conflict(): void
    {
        $owner = $this->makeOwner();
        $machine = $this->makeBookableMachine($owner);
        $buyer1 = $this->makeBuyer();
        $buyer2 = $this->makeBuyer();

        $booking1 = $this->pendingBooking($machine, $buyer1, ['booking_number' => 'BK-A']);
        // Confirm booking1 first (no conflicting accepted/confirmed booking yet; booking2 not created).
        $this->actingAs($owner)->patch(route('owner.booking-requests.accept', $booking1))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking1->fresh()->status);

        // Simulate a stale/legacy pending request that slipped in for the same slot (e.g. created before conflict existed).
        $booking2 = $this->pendingBooking($machine, $buyer2, ['booking_number' => 'BK-B']);

        $this->actingAs($owner)->patch(route('owner.booking-requests.accept', $booking2))
            ->assertSessionHasErrors('booking');

        $this->assertSame(Booking::STATUS_PENDING, $booking2->fresh()->status);
    }

    public function test_owner_cannot_start_work_before_scheduled_start(): void
    {
        Carbon::setTestNow('2026-12-18 03:30:00'); // 09:00 IST
        $owner = $this->makeOwner();
        $machine = $this->makeBookableMachine($owner);
        $buyer = $this->makeBuyer();
        $booking = $this->pendingBooking($machine, $buyer, [
            'status' => Booking::STATUS_CONFIRMED,
            'accepted_at' => now(),
            'start_time' => '10:00:00',
        ]);

        $this->actingAs($owner)->patch(route('owner.booking-requests.start-work', $booking))
            ->assertSessionHasErrors('booking');
        $this->assertNull($booking->fresh()->work_started_at);
    }

    public function test_full_lifecycle_without_payment(): void
    {
        $owner = $this->makeOwner();
        $machine = $this->makeBookableMachine($owner);
        $buyer = $this->makeBuyer();
        $booking = $this->pendingBooking($machine, $buyer, [
            'required_date' => '2026-12-18',
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
            'required_hours' => 1.00,
            'total_amount' => 500.00,
        ]);

        $this->actingAs($owner)->patch(route('owner.booking-requests.accept', $booking))->assertSessionHasNoErrors();
        $booking->refresh();
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->status);

        Carbon::setTestNow('2026-12-18 03:35:00'); // 09:05 IST
        $this->actingAs($owner)->patch(route('owner.booking-requests.start-work', $booking))->assertSessionHasNoErrors();
        $booking->refresh();
        $this->assertSame(Booking::STATUS_IN_PROGRESS, $booking->status);
        $this->assertNotNull($booking->work_started_at);

        Carbon::setTestNow('2026-12-18 04:35:00'); // 10:05 IST
        $this->actingAs($owner)->patch(route('owner.booking-requests.finish-work', $booking))->assertSessionHasNoErrors();
        $booking->refresh();
        $this->assertSame(Booking::STATUS_IN_PROGRESS, $booking->status);
        $this->assertNotNull($booking->work_completed_at);
        $this->assertNull($booking->completion_confirmed_at);

        $this->actingAs($buyer)->patch(route('buyer.booking-requests.confirm-completion', $booking))->assertSessionHasNoErrors();
        $booking->refresh();
        $this->assertSame(Booking::STATUS_COMPLETED, $booking->status);
        $this->assertNotNull($booking->completion_confirmed_at);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_buyer_cannot_confirm_completion_before_owner_finishes_work(): void
    {
        $owner = $this->makeOwner();
        $machine = $this->makeBookableMachine($owner);
        $buyer = $this->makeBuyer();
        $booking = $this->pendingBooking($machine, $buyer, [
            'status' => Booking::STATUS_IN_PROGRESS,
            'accepted_at' => now()->subHour(),
            'work_started_at' => now()->subMinutes(30),
        ]);

        $this->actingAs($buyer)->patch(route('buyer.booking-requests.confirm-completion', $booking))
            ->assertSessionHasErrors('booking');

        $this->assertSame(Booking::STATUS_IN_PROGRESS, $booking->fresh()->status);
        $this->assertNull($booking->fresh()->completion_confirmed_at);
    }

    public function test_unauthorized_users_cannot_perform_owner_or_buyer_actions(): void
    {
        $owner = $this->makeOwner();
        $otherOwner = $this->makeOwner();
        $machine = $this->makeBookableMachine($owner);
        $buyer = $this->makeBuyer();
        $otherBuyer = $this->makeBuyer();
        $booking = $this->pendingBooking($machine, $buyer);

        $this->actingAs($otherOwner)->patch(route('owner.booking-requests.accept', $booking))->assertForbidden();
        $this->actingAs($buyer)->patch(route('owner.booking-requests.accept', $booking))->assertForbidden();
        $this->actingAs($otherBuyer)->patch(route('buyer.booking-requests.cancel', $booking))->assertForbidden();
        $this->actingAs($owner)->patch(route('buyer.booking-requests.cancel', $booking))->assertForbidden();
    }

    public function test_duplicate_finish_and_duplicate_confirm_are_rejected(): void
    {
        $owner = $this->makeOwner();
        $machine = $this->makeBookableMachine($owner);
        $buyer = $this->makeBuyer();
        $booking = $this->pendingBooking($machine, $buyer, [
            'status' => Booking::STATUS_IN_PROGRESS,
            'accepted_at' => now()->subHours(2),
            'work_started_at' => now()->subHour(),
            'work_completed_at' => now()->subMinutes(10),
        ]);

        $this->actingAs($owner)->patch(route('owner.booking-requests.finish-work', $booking))
            ->assertSessionHasErrors('booking');

        // Once completed, confirm endpoint should reject further confirmation attempts.
        $booking->status = Booking::STATUS_COMPLETED;
        $booking->completion_confirmed_at = now();
        $booking->save();

        $this->actingAs($buyer)->patch(route('buyer.booking-requests.confirm-completion', $booking))
            ->assertSessionHasErrors('booking');

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_acceptance_fails_when_machine_becomes_ineligible(): void
    {
        $owner = $this->makeOwner();
        $machine = $this->makeBookableMachine($owner);
        $buyer = $this->makeBuyer();
        $booking = $this->pendingBooking($machine, $buyer);

        $machine->operational_status = Machine::OPERATION_INACTIVE;
        $machine->save();

        $this->actingAs($owner)->patch(route('owner.booking-requests.accept', $booking))
            ->assertSessionHasErrors('booking');

        $booking->refresh();
        $this->assertSame(Booking::STATUS_PENDING, $booking->status);
        $this->assertNull($booking->accepted_at);
    }

    public function test_owner_cannot_finish_work_before_start_and_buyer_cannot_confirm_others_booking(): void
    {
        $owner = $this->makeOwner();
        $otherOwner = $this->makeOwner();
        $machine = $this->makeBookableMachine($owner);
        $buyer = $this->makeBuyer();
        $otherBuyer = $this->makeBuyer();
        $booking = $this->pendingBooking($machine, $buyer, [
            'status' => Booking::STATUS_CONFIRMED,
            'accepted_at' => now(),
        ]);

        $this->actingAs($owner)->patch(route('owner.booking-requests.finish-work', $booking))
            ->assertSessionHasErrors('booking');

        // Move to awaiting confirmation.
        $booking->status = Booking::STATUS_IN_PROGRESS;
        $booking->work_started_at = now()->subHour();
        $booking->work_completed_at = now()->subMinutes(5);
        $booking->save();

        $this->actingAs($otherBuyer)->patch(route('buyer.booking-requests.confirm-completion', $booking))
            ->assertForbidden();
        $this->actingAs($otherOwner)->patch(route('owner.booking-requests.finish-work', $booking))
            ->assertForbidden();

        $this->assertSame(Booking::STATUS_IN_PROGRESS, $booking->fresh()->status);
        $this->assertNull($booking->fresh()->completion_confirmed_at);
    }

    public function test_reject_and_cancel_invalid_transitions_are_blocked(): void
    {
        $owner = $this->makeOwner();
        $machine = $this->makeBookableMachine($owner);
        $buyer = $this->makeBuyer();
        $confirmed = $this->pendingBooking($machine, $buyer, [
            'booking_number' => 'BK-CONFIRMED',
            'status' => Booking::STATUS_CONFIRMED,
            'accepted_at' => now(),
        ]);

        $this->actingAs($owner)->patch(route('owner.booking-requests.reject', $confirmed), ['rejection_reason' => 'No'])
            ->assertSessionHasErrors('booking');
        $this->actingAs($buyer)->patch(route('buyer.booking-requests.cancel', $confirmed))
            ->assertSessionHasErrors('booking');

        $confirmed->refresh();
        $this->assertSame(Booking::STATUS_CONFIRMED, $confirmed->status);
        $this->assertNull($confirmed->cancelled_at);
    }
}
