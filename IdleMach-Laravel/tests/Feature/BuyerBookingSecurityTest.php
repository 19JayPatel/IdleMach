<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Company;
use App\Models\Machine;
use App\Models\MachineAvailabilityException;
use App\Models\MachineReservedPeriod;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GuardsMysqlSafety;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class BuyerBookingSecurityTest extends TestCase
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
        Event::forget('eloquent.created: '.Booking::class);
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

    private function makeBookableMachine(): Machine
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
        $machine->weeklySchedules()->create([
            'machine_id' => $machine->id,
            'day_of_week' => 5,
            'is_active' => true,
            'start_time' => '09:00:00',
            'end_time' => '18:00:00',
        ]);

        return $machine;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'required_date' => '2026-12-18',
            'start_time' => '10:00',
            'end_time' => '11:00',
            'work_description' => 'CNC cutting for sample parts.',
        ], $overrides);
    }

    private function createExistingBooking(Machine $machine, string $status): Booking
    {
        $booking = new Booking();
        foreach ([
            'machine_id' => $machine->id,
            'buyer_id' => $this->makeBuyer()->id,
            'booking_number' => 'BK-SEC-'.strtoupper($status),
            'required_date' => '2026-12-18',
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'required_hours' => 1,
            'work_description' => 'Existing',
            'hourly_rate' => 500,
            'total_amount' => 500,
            'status' => $status,
        ] as $key => $value) {
            $booking->{$key} = $value;
        }
        $booking->save();

        return $booking;
    }

    private function csrfMiddleware(): PreventRequestForgery
    {
        // The framework intentionally skips CSRF checks while running tests.
        // This subclass exercises the real token comparison path instead.
        return new class($this->app, $this->app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        };
    }

    public function test_completed_booking_remains_capacity_binding(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine();
        $this->createExistingBooking($machine, Booking::STATUS_COMPLETED);

        $this->from(route('machines.show', $machine))
            ->actingAs($buyer)
            ->post(route('buyer.machines.bookings.store', $machine), $this->payload())
            ->assertSessionHasErrors('start_time');

        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_unknown_booking_status_is_conservatively_binding(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine();
        $this->createExistingBooking($machine, 'needs_manual_review');

        $this->from(route('machines.show', $machine))
            ->actingAs($buyer)
            ->post(route('buyer.machines.bookings.store', $machine), $this->payload())
            ->assertSessionHasErrors('start_time');

        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_rejected_booking_releases_capacity(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine();
        $this->createExistingBooking($machine, Booking::STATUS_REJECTED);

        $this->actingAs($buyer)
            ->post(route('buyer.machines.bookings.store', $machine), $this->payload())
            ->assertRedirect();

        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_booking_transaction_rolls_back_after_persistence_failure(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine();

        Event::listen('eloquent.created: '.Booking::class, function (): void {
            throw new \RuntimeException('forced persistence failure');
        });

        try {
            $this->withoutExceptionHandling()
                ->actingAs($buyer)
                ->post(route('buyer.machines.bookings.store', $machine), $this->payload());
            $this->fail('Expected the forced persistence failure to be thrown.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('forced persistence failure', $exception->getMessage());
        } finally {
            Event::forget('eloquent.created: '.Booking::class);
        }

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_real_csrf_middleware_rejects_missing_token(): void
    {
        $session = $this->app['session']->driver();
        $session->start();

        $request = Request::create('/buyer/machines/1/bookings', 'POST');
        $request->setLaravelSession($session);

        $this->expectException(TokenMismatchException::class);

        $this->csrfMiddleware()->handle($request, fn () => new Response('handled'));
    }

    public function test_real_csrf_middleware_rejects_invalid_token(): void
    {
        $session = $this->app['session']->driver();
        $session->start();
        $session->put('_token', str_repeat('a', 40));

        $request = Request::create('/buyer/machines/1/bookings', 'POST', ['_token' => 'invalid-token']);
        $request->setLaravelSession($session);

        $this->expectException(TokenMismatchException::class);

        $this->csrfMiddleware()->handle($request, fn () => new Response('handled'));
    }

    public function test_final_submission_rejects_reserved_period_created_after_availability_check(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine();

        $this->actingAs($buyer)->postJson(
            route('buyer.machines.availability-check', $machine),
            ['required_date' => '2026-12-18', 'start_time' => '10:00', 'end_time' => '11:00']
        )->assertOk()->assertJson(['available' => true]);

        $machine->reservedPeriods()->create([
            'machine_id' => $machine->id,
            'reserved_date' => '2026-12-18',
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'reason' => 'Maintenance',
            'status' => MachineReservedPeriod::STATUS_ACTIVE,
        ]);

        $this->from(route('machines.show', $machine))
            ->actingAs($buyer)
            ->post(route('buyer.machines.bookings.store', $machine), $this->payload())
            ->assertSessionHasErrors('start_time');

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_final_submission_rejects_exception_created_after_availability_check(): void
    {
        $buyer = $this->makeBuyer();
        $machine = $this->makeBookableMachine();

        $this->actingAs($buyer)->postJson(
            route('buyer.machines.availability-check', $machine),
            ['required_date' => '2026-12-18', 'start_time' => '10:00', 'end_time' => '11:00']
        )->assertOk()->assertJson(['available' => true]);

        $machine->availabilityExceptions()->create([
            'machine_id' => $machine->id,
            'exception_date' => '2026-12-18',
            'exception_type' => MachineAvailabilityException::TYPE_CLOSED,
            'reason' => 'Holiday',
        ]);

        $this->from(route('machines.show', $machine))
            ->actingAs($buyer)
            ->post(route('buyer.machines.bookings.store', $machine), $this->payload())
            ->assertSessionHasErrors('start_time');

        $this->assertDatabaseCount('bookings', 0);
    }
}
