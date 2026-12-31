<?php

declare(strict_types=1);

namespace Tests\Concurrent\Mysql;

use App\Models\Booking;
use App\Models\Company;
use App\Models\Machine;
use App\Models\MachineAvailabilityException;
use App\Models\MachineReservedPeriod;
use App\Models\User;
use App\Support\BookingTime;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concurrent\Mysql\Support\ConcurrencyRunner;
use Tests\Concurrent\Mysql\Support\MysqlEnvironmentGuard;
use Tests\TestCase;

/**
 * MySQL-only concurrency harness.
 *
 * This test is intentionally outside tests/Feature so the normal SQLite suite
 * never discovers it. Fixtures are committed by the parent process and visible
 * to every independent PHP worker.
 */
class MysqlConcurrencyTest extends TestCase
{
    /** @var array<string, string> */
    private array $processEnvironment = [];

    /** @var array{connection_id: int, db_name: string, db_user: string} */
    private array $safety = [];

    /** @var list<int> */
    private array $userIds = [];

    /** @var list<int> */
    private array $companyIds = [];

    /** @var list<int> */
    private array $machineIds = [];

    /** @var list<string> */
    private array $runDirectories = [];

    protected function setUp(): void
    {
        // Capture before Laravel can load .env values.
        $this->processEnvironment = MysqlEnvironmentGuard::captureProcessEnvironment();

        parent::setUp();

        $this->safety = MysqlEnvironmentGuard::assertBootstrapped($this->processEnvironment);
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->app) && $this->machineIds !== []) {
                $this->deleteHarnessRecords();
            }

            foreach ($this->runDirectories as $directory) {
                $this->deleteDirectory($directory);
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_all_workers_and_parent_use_the_isolated_mysql_database(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('idlemach_phase5_test', $this->safety['db_name']);
        $this->assertSame('idlemach_tester@localhost', $this->safety['db_user']);
    }

    public function test_booking_timezone_is_ist_while_system_timezone_is_utc(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('Asia/Kolkata', config('app.booking_timezone'));
        $this->assertSame('Asia/Kolkata', BookingTime::timezone());
        $this->assertStringContainsString('IST', BookingTime::label());
    }

    public function test_identical_booking_slots_allow_exactly_one_success(): void
    {
        for ($iteration = 1; $iteration <= $this->repetitions(); $iteration++) {
            $fixture = $this->createFixture();
            $operations = [
                'buyer-a' => $this->bookingOperation('buyer-a', $fixture['buyers'][0], $fixture['machine'], $fixture['date'], '10:00', '11:00'),
                'buyer-b' => $this->bookingOperation('buyer-b', $fixture['buyers'][1], $fixture['machine'], $fixture['date'], '10:00', '11:00'),
            ];

            $results = $this->runWorkers('identical-slot', $operations);
            $this->assertExactlyOneSuccess($results, 'identical slot');
            $this->assertControlledFailures($results);

            $bookings = Booking::query()->where('machine_id', $fixture['machine']->id)->get();
            $this->assertCount(1, $bookings, 'Only one binding booking may persist for an identical slot.');
            $this->assertSame(Booking::STATUS_PENDING, $bookings->first()->status);
            $this->assertSame('10:00:00', $bookings->first()->start_time);
            $this->assertSame('11:00:00', $bookings->first()->end_time);
        }
    }

    public function test_partially_overlapping_booking_slots_allow_exactly_one_success(): void
    {
        for ($iteration = 1; $iteration <= $this->repetitions(); $iteration++) {
            $fixture = $this->createFixture();
            $operations = [
                'buyer-a' => $this->bookingOperation('buyer-a', $fixture['buyers'][0], $fixture['machine'], $fixture['date'], '10:00', '11:00'),
                'buyer-b' => $this->bookingOperation('buyer-b', $fixture['buyers'][1], $fixture['machine'], $fixture['date'], '10:30', '11:30'),
            ];

            $results = $this->runWorkers('partial-overlap', $operations);
            $this->assertExactlyOneSuccess($results, 'partial overlap');
            $this->assertControlledFailures($results);

            $bookings = Booking::query()->where('machine_id', $fixture['machine']->id)->get();
            $this->assertCount(1, $bookings, 'Overlapping binding bookings must not coexist.');
            $this->assertSame(Booking::STATUS_PENDING, $bookings->first()->status);
        }
    }

    public function test_adjacent_booking_slots_both_succeed(): void
    {
        for ($iteration = 1; $iteration <= $this->repetitions(); $iteration++) {
            $fixture = $this->createFixture();
            $operations = [
                'buyer-a' => $this->bookingOperation('buyer-a', $fixture['buyers'][0], $fixture['machine'], $fixture['date'], '10:00', '11:00'),
                'buyer-b' => $this->bookingOperation('buyer-b', $fixture['buyers'][1], $fixture['machine'], $fixture['date'], '11:00', '12:00'),
            ];

            $results = $this->runWorkers('adjacent-slots', $operations);
            $this->assertAllSucceeded($results);

            $bookings = Booking::query()->where('machine_id', $fixture['machine']->id)->get();
            $this->assertCount(2, $bookings);
            $this->assertNoBindingOverlap($bookings);
        }
    }

    public function test_same_slot_on_different_machines_both_succeed(): void
    {
        for ($iteration = 1; $iteration <= $this->repetitions(); $iteration++) {
            $fixtureA = $this->createFixture();
            $fixtureB = $this->createFixture();
            $operations = [
                'buyer-a' => $this->bookingOperation('buyer-a', $fixtureA['buyers'][0], $fixtureA['machine'], $fixtureA['date'], '10:00', '11:00'),
                'buyer-b' => $this->bookingOperation('buyer-b', $fixtureB['buyers'][0], $fixtureB['machine'], $fixtureB['date'], '10:00', '11:00'),
            ];

            $results = $this->runWorkers('different-machines', $operations);
            $this->assertAllSucceeded($results);

            $bookingA = Booking::query()->where('machine_id', $fixtureA['machine']->id)->first();
            $bookingB = Booking::query()->where('machine_id', $fixtureB['machine']->id)->first();

            $this->assertNotNull($bookingA, 'Expected a persisted booking for machine A.');
            $this->assertNotNull($bookingB, 'Expected a persisted booking for machine B.');
            $this->assertSame($fixtureA['buyers'][0]->id, $bookingA->buyer_id);
            $this->assertSame($fixtureB['buyers'][0]->id, $bookingB->buyer_id);
            $this->assertSame($fixtureA['date'], $bookingA->required_date?->toDateString());
            $this->assertSame($fixtureB['date'], $bookingB->required_date?->toDateString());
            $this->assertSame('10:00:00', $bookingA->start_time);
            $this->assertSame('11:00:00', $bookingA->end_time);
            $this->assertSame('10:00:00', $bookingB->start_time);
            $this->assertSame('11:00:00', $bookingB->end_time);
            $this->assertSame(Booking::STATUS_PENDING, $bookingA->status);
            $this->assertSame(Booking::STATUS_PENDING, $bookingB->status);
            $this->assertSame(1, Booking::query()->where('machine_id', $fixtureA['machine']->id)->count());
            $this->assertSame(1, Booking::query()->where('machine_id', $fixtureB['machine']->id)->count());
        }
    }

    public function test_booking_vs_reserved_period_booking_first_leaves_one_valid_record(): void
    {
        for ($iteration = 1; $iteration <= $this->repetitions(); $iteration++) {
            $fixture = $this->createFixture();
            $operations = [
                'buyer' => $this->bookingOperation('buyer', $fixture['buyers'][0], $fixture['machine'], $fixture['date'], '10:00', '11:00'),
                'owner' => $this->reservedOperation($fixture['owner'], $fixture['machine'], $fixture['date'], '10:00', '11:00'),
            ];

            $results = $this->runWorkers('booking-vs-reserved-booking-first', $operations, 'buyer');

            $this->assertTrue($results['buyer']['result']['succeeded'] ?? false);
            $this->assertFalse($results['owner']['result']['succeeded'] ?? true);
            $this->assertControlledFailures($results);

            $this->assertSame(1, Booking::query()->where('machine_id', $fixture['machine']->id)->count());
            $this->assertSame(0, MachineReservedPeriod::query()->where('machine_id', $fixture['machine']->id)->count());
        }
    }

    public function test_booking_vs_reserved_period_owner_first_leaves_one_valid_record(): void
    {
        for ($iteration = 1; $iteration <= $this->repetitions(); $iteration++) {
            $fixture = $this->createFixture();
            $operations = [
                'buyer' => $this->bookingOperation('buyer', $fixture['buyers'][0], $fixture['machine'], $fixture['date'], '10:00', '11:00'),
                'owner' => $this->reservedOperation($fixture['owner'], $fixture['machine'], $fixture['date'], '10:00', '11:00'),
            ];

            $results = $this->runWorkers('booking-vs-reserved-owner-first', $operations, 'owner');

            $this->assertFalse($results['buyer']['result']['succeeded'] ?? true);
            $this->assertTrue($results['owner']['result']['succeeded'] ?? false);
            $this->assertControlledFailures($results);

            $this->assertSame(0, Booking::query()->where('machine_id', $fixture['machine']->id)->count());
            $this->assertSame(1, MachineReservedPeriod::query()->where('machine_id', $fixture['machine']->id)->count());
        }
    }

    public function test_booking_vs_exception_booking_first_leaves_one_valid_state(): void
    {
        for ($iteration = 1; $iteration <= $this->repetitions(); $iteration++) {
            $fixture = $this->createFixture();
            $operations = [
                'buyer' => $this->bookingOperation('buyer', $fixture['buyers'][0], $fixture['machine'], $fixture['date'], '10:00', '11:00'),
                'owner' => $this->exceptionOperation($fixture['owner'], $fixture['machine'], $fixture['date']),
            ];

            $results = $this->runWorkers('booking-vs-exception-booking-first', $operations, 'buyer');

            $this->assertTrue($results['buyer']['result']['succeeded'] ?? false);
            $this->assertFalse($results['owner']['result']['succeeded'] ?? true);
            $this->assertControlledFailures($results);

            $this->assertSame(1, Booking::query()->where('machine_id', $fixture['machine']->id)->count());
            $this->assertSame(0, MachineAvailabilityException::query()->where('machine_id', $fixture['machine']->id)->count());
        }
    }

    public function test_booking_vs_exception_owner_first_leaves_one_valid_state(): void
    {
        for ($iteration = 1; $iteration <= $this->repetitions(); $iteration++) {
            $fixture = $this->createFixture();
            $operations = [
                'buyer' => $this->bookingOperation('buyer', $fixture['buyers'][0], $fixture['machine'], $fixture['date'], '10:00', '11:00'),
                'owner' => $this->exceptionOperation($fixture['owner'], $fixture['machine'], $fixture['date']),
            ];

            $results = $this->runWorkers('booking-vs-exception-owner-first', $operations, 'owner');

            $this->assertFalse($results['buyer']['result']['succeeded'] ?? true);
            $this->assertTrue($results['owner']['result']['succeeded'] ?? false);
            $this->assertControlledFailures($results);

            $this->assertSame(0, Booking::query()->where('machine_id', $fixture['machine']->id)->count());
            $this->assertSame(1, MachineAvailabilityException::query()->where('machine_id', $fixture['machine']->id)->count());
        }
    }

    public function test_held_machine_row_lock_causes_bounded_failure_and_full_rollback(): void
    {
        $fixture = $this->createFixture();
        $operations = [
            'buyer' => $this->bookingOperation('buyer', $fixture['buyers'][0], $fixture['machine'], $fixture['date'], '10:00', '11:00'),
        ];

        $pdo = $this->openPdoConnection();
        $released = false;

        try {
            $pdo->beginTransaction();
            $statement = $pdo->prepare('SELECT id FROM machines WHERE id = ? FOR UPDATE');
            $statement->execute([$fixture['machine']->id]);
            $this->assertNotEmpty($statement->fetchAll());

            $results = $this->runWorkers('lock-timeout', $operations);

            $this->assertFalse($results['buyer']['result']['succeeded'] ?? true);
            $this->assertControlledFailures($results);
            $this->assertSame(0, Booking::query()->where('machine_id', $fixture['machine']->id)->count());

            $pdo->rollBack();
            $released = true;
        } finally {
            if (! $released && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $pdo = null;
        }

        // The machine remains usable once the lock is released.
        $this->actingAs($fixture['buyers'][0])
            ->post(route('buyer.machines.bookings.store', $fixture['machine']), $this->bookingPayload($fixture['date'], '10:00', '11:00'))
            ->assertRedirect();

        $this->assertSame(1, Booking::query()->where('machine_id', $fixture['machine']->id)->count());
    }

    #[TestWith(['accept', 'confirmed', 1])]
    #[TestWith(['accept-cancel', 'confirmed|cancelled', 1])]
    #[TestWith(['cancel', 'cancelled', 1])]
    #[TestWith(['expire', 'expired', 2])]
    #[TestWith(['reschedule', 'confirmed', 2])]
    #[TestWith(['duplicate', 'pending', 1])]
    public function test_competing_actions(string $action, string $expected, int $alerts): void
    {
        $fixture = $this->createFixture();
        $buyer = $fixture['buyers'][0];
        $owner = $fixture['owner'];
        $machine = $fixture['machine'];
        $date = $fixture['date'];
        $op = $this->bookingOperation('a', $buyer, $machine, $date, '10:00', '11:00');
        if ($action !== 'duplicate') {
            $booking = $this->createExistingBooking($machine, $buyer, $date, $action === 'reschedule' ? 'confirmed' : 'pending');
            if ($action === 'expire') {
                $booking->forceFill(['created_at' => now()->subDays(2)])->save();
            }
            $route = match ($action) {
                'cancel' => 'buyer.booking-requests.cancel',
                'reschedule' => 'buyer.reschedule',
                default => 'owner.booking-requests.accept',
            };
            $op = [
                'kind' => in_array($action, ['expire', 'accept-cancel'], true) ? 'accept' : $action,
                'user_id' => in_array($action, ['cancel', 'reschedule']) ? $buyer->id : $owner->id,
                'uri' => $this->routePath(route($route, $booking)),
                'method' => $action === 'reschedule' ? 'POST' : 'PATCH',
                'payload' => $action === 'reschedule' ? $this->bookingPayload($date, '12:00', '13:00') : [],
            ];
        }
        $second = $op;
        if ($action === 'accept-cancel') {
            $second['kind'] = 'cancel';
            $second['user_id'] = $buyer->id;
            $second['uri'] = $this->routePath(route('buyer.booking-requests.cancel', $booking));
        }
        if ($action === 'expire') {
            $second['kind'] = 'expire';
        }
        $results = $this->runWorkers($action, ['a' => $op, 'b' => $second]);
        $this->assertExactlyOneSuccess($results, $action);
        foreach ($results as $entry) {
            $this->assertLessThan(500, $entry['result']['status']);
        }
        $saved = $machine->bookings()->sole();
        $this->assertContains($saved->status, explode('|', $expected));
        $this->assertSame($action === 'reschedule', $saved->proposal !== null);
        $this->assertSame($alerts, $buyer->notifications()->count() + $owner->notifications()->count());
    }

    public function test_unknown_booking_status_remains_conservatively_binding(): void
    {
        $fixture = $this->createFixture();
        $this->createExistingBooking($fixture['machine'], $fixture['buyers'][1], $fixture['date'], 'needs_manual_review');

        $operations = [
            'buyer' => $this->bookingOperation('buyer', $fixture['buyers'][0], $fixture['machine'], $fixture['date'], '10:00', '11:00'),
        ];

        $results = $this->runWorkers('unknown-status', $operations);

        $this->assertFalse($results['buyer']['result']['succeeded'] ?? true);
        $this->assertControlledFailures($results);
        $this->assertSame(1, Booking::query()->where('machine_id', $fixture['machine']->id)->count());
        $this->assertSame(
            'needs_manual_review',
            Booking::query()->where('machine_id', $fixture['machine']->id)->value('status')
        );
    }

    /**
     * @return array{date: string, owner: User, company: Company, machine: Machine, buyers: array{0: User, 1: User}}
     */
    private function createFixture(): array
    {
        $suffix = strtolower(Str::random(10));
        $date = BookingTime::today()->addDay()->toDateString();
        $dayOfWeek = BookingTime::parseDate($date)?->dayOfWeekIso;

        if ($dayOfWeek === null) {
            $this->fail('Unable to resolve the business-local day of week.');
        }

        $owner = User::factory()->create([
            'name' => 'Phase5 Owner '.$suffix,
            'email' => 'phase5-owner-'.$suffix.'@example.test',
            'role' => User::ROLE_OWNER,
            'status' => User::STATUS_ACTIVE,
        ]);
        $this->userIds[] = $owner->id;

        $company = Company::factory()->create([
            'user_id' => $owner->id,
            'company_name' => 'Phase 5 Test Company '.$suffix,
            'email' => 'phase5-company-'.$suffix.'@example.test',
        ]);
        $this->companyIds[] = $company->id;

        $machine = Machine::factory()->create([
            'company_id' => $company->id,
            'machine_code' => 'MCH-CC-'.strtoupper($suffix),
            'name' => 'Concurrency Machine '.$suffix,
            'hourly_rate' => 500.00,
            'approval_status' => Machine::APPROVAL_APPROVED,
            'operational_status' => Machine::OPERATION_ACTIVE,
            'approved_by' => null,
            'approved_at' => null,
        ]);
        $this->machineIds[] = $machine->id;

        $machine->weeklySchedules()->create([
            'day_of_week' => $dayOfWeek,
            'is_active' => true,
            'start_time' => '09:00:00',
            'end_time' => '18:00:00',
        ]);

        $buyers = [];
        foreach (['a', 'b'] as $label) {
            $buyer = User::factory()->create([
                'name' => 'Phase5 Buyer '.$label.' '.$suffix,
                'email' => 'phase5-buyer-'.$label.'-'.$suffix.'@example.test',
                'role' => User::ROLE_BUYER,
                'status' => User::STATUS_ACTIVE,
            ]);
            $this->userIds[] = $buyer->id;
            $buyers[] = $buyer;
        }

        return [
            'date' => $date,
            'owner' => $owner,
            'company' => $company,
            'machine' => $machine,
            'buyers' => [$buyers[0], $buyers[1]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function bookingPayload(string $date, string $start, string $end): array
    {
        return [
            'required_date' => $date,
            'start_time' => $start,
            'end_time' => $end,
            'work_description' => 'MySQL concurrency verification.',
            'material' => 'Aluminum',
            'quantity' => 1,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function bookingOperation(string $workerId, User $buyer, Machine $machine, string $date, string $start, string $end): array
    {
        return [
            'kind' => 'booking',
            'user_id' => $buyer->id,
            'uri' => $this->routePath(route('buyer.machines.bookings.store', $machine)),
            'method' => 'POST',
            'payload' => $this->bookingPayload($date, $start, $end),
            'worker_id' => $workerId,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function reservedOperation(User $owner, Machine $machine, string $date, string $start, string $end): array
    {
        return [
            'kind' => 'reserved_period',
            'user_id' => $owner->id,
            'uri' => $this->routePath(route('owner.machines.reserved-periods.store', $machine)),
            'method' => 'POST',
            'payload' => [
                'reserved_date' => $date,
                'start_time' => $start,
                'end_time' => $end,
                'reason' => 'MySQL concurrency verification.',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function exceptionOperation(User $owner, Machine $machine, string $date): array
    {
        return [
            'kind' => 'availability_exception',
            'user_id' => $owner->id,
            'uri' => $this->routePath(route('owner.machines.availability-exceptions.store', $machine)),
            'method' => 'POST',
            'payload' => [
                'exception_date' => $date,
                'exception_type' => MachineAvailabilityException::TYPE_CLOSED,
                'reason' => 'MySQL concurrency verification.',
            ],
        ];
    }

    private function createExistingBooking(Machine $machine, User $buyer, string $date, string $status): Booking
    {
        $booking = new Booking;
        $booking->machine_id = $machine->id;
        $booking->buyer_id = $buyer->id;
        $booking->booking_number = 'BK-CC-'.strtoupper(Str::random(12));
        $booking->required_date = $date;
        $booking->start_time = '10:00:00';
        $booking->end_time = '11:00:00';
        $booking->required_hours = 1;
        $booking->work_description = 'Existing concurrency fixture.';
        $booking->hourly_rate = 500;
        $booking->total_amount = 500;
        $booking->status = $status;
        $booking->save();

        return $booking;
    }

    /**
     * @param  array<string, array<string, mixed>>  $operations
     * @return array<string, array{exit_code: int, result: array<string, mixed>, stdout: string, stderr: string}>
     */
    private function runWorkers(string $scenario, array $operations, ?string $firstWorker = null): array
    {
        $directory = $this->makeRunDirectory($scenario);
        $configuration = [
            'barrier_dir' => $directory,
            'operations' => $operations,
            'lock_wait_timeout' => 2,
        ];

        if ($firstWorker !== null) {
            if (! array_key_exists($firstWorker, $operations)) {
                $this->fail(sprintf('Unknown ordered worker %s.', $firstWorker));
            }

            $releaseGates = [];
            $orderedGates = [];

            foreach (array_keys($operations) as $workerId) {
                if ($workerId === $firstWorker) {
                    continue;
                }

                $gate = 'release-'.$workerId;
                $releaseGates[$workerId] = $gate;
                $orderedGates[$gate] = 'started-'.$firstWorker;
            }

            $configuration['release_gates'] = $releaseGates;
            $configuration['ordered_gates'] = $orderedGates;
        }

        $results = ConcurrencyRunner::run(
            $configuration,
            array_keys($operations),
            __DIR__.'/worker.php',
            90.0
        );

        $this->assertWorkerEvidence($results);

        return $results;
    }

    /**
     * @param  array<string, array{exit_code: int, result: array<string, mixed>, stdout: string, stderr: string}>  $results
     */
    private function assertWorkerEvidence(array $results): void
    {
        foreach ($results as $id => $entry) {
            $result = $entry['result'];
            $this->assertSame(0, $entry['exit_code'], sprintf(
                'Worker %s exited with code %d. stderr: %s',
                $id,
                $entry['exit_code'],
                substr($entry['stderr'], 0, 500)
            ));
            $this->assertTrue((bool) ($result['ok'] ?? false), sprintf(
                'Worker %s failed: %s',
                $id,
                (string) ($result['reason'] ?? 'unknown reason')
            ));
            $this->assertSame($this->safety['db_name'], $result['db_name'] ?? null);
            $this->assertSame($this->safety['db_user'], $result['db_user'] ?? null);
        }

        $pids = array_values(array_map(
            fn (array $entry): mixed => $entry['result']['pid'] ?? null,
            $results
        ));
        $connectionIds = array_values(array_map(
            fn (array $entry): mixed => $entry['result']['connection_id'] ?? null,
            $results
        ));
        $startedAt = array_values(array_map(
            fn (array $entry): float => (float) ($entry['result']['started_at'] ?? 0),
            $results
        ));

        $this->assertCount(count($results), array_unique($pids), 'Workers must be independent PHP processes.');
        $this->assertCount(count($results), array_unique($connectionIds), 'Workers must use independent MySQL connections.');
        $this->assertNotContains(
            $this->safety['connection_id'],
            $connectionIds,
            'Workers must not reuse the parent MySQL connection.'
        );
        $this->assertLessThan(10.0, max($startedAt) - min($startedAt), 'Workers must pass the synchronization barrier together.');
    }

    /**
     * @param  array<string, array{exit_code: int, result: array<string, mixed>, stdout: string, stderr: string}>  $results
     */
    private function assertExactlyOneSuccess(array $results, string $scenario): void
    {
        $successes = array_filter(
            $results,
            fn (array $entry): bool => (bool) ($entry['result']['succeeded'] ?? false)
        );

        $this->assertCount(1, $successes, sprintf('Expected exactly one success for %s.', $scenario));
    }

    /**
     * @param  array<string, array{exit_code: int, result: array<string, mixed>, stdout: string, stderr: string}>  $results
     */
    private function assertAllSucceeded(array $results): void
    {
        foreach ($results as $id => $entry) {
            $result = $entry['result'] ?? [];
            if ((bool) ($result['succeeded'] ?? false)) {
                continue;
            }

            $diagnostics = [
                'worker' => $id,
                'operation' => $result['operation'] ?? null,
                'ok' => $result['ok'] ?? null,
                'phase' => $result['phase'] ?? null,
                'reason' => $result['reason'] ?? null,
                'exception' => $result['exception'] ?? null,
                'status' => $result['status'] ?? null,
                'location' => $result['location'] ?? null,
                'errors' => $result['errors'] ?? [],
                'json' => $result['json'] ?? null,
                'pid' => $result['pid'] ?? null,
                'connection_id' => $result['connection_id'] ?? null,
                'db_name' => $result['db_name'] ?? null,
                'db_user' => $result['db_user'] ?? null,
                'started_at' => $result['started_at'] ?? null,
                'finished_at' => $result['finished_at'] ?? null,
                'exit_code' => $entry['exit_code'] ?? null,
                'stderr' => $this->sanitizeDiagnosticOutput((string) ($entry['stderr'] ?? '')),
                'stdout' => $this->sanitizeDiagnosticOutput((string) ($entry['stdout'] ?? '')),
            ];

            $this->fail(
                sprintf('Worker %s did not succeed (diagnostics): %s', $id, json_encode($diagnostics, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES))
            );
        }
    }

    private function sanitizeDiagnosticOutput(string $output): string
    {
        $output = preg_replace('/(?i)(DB_PASSWORD=)\S+/', '$1[REDACTED]', $output) ?? $output;
        $output = preg_replace('/(?i)(password["\']?\s*[:=]\s*["\']?)([^"\'\s,}]+)/', '$1[REDACTED]', $output) ?? $output;
        $output = preg_replace('/(?i)(cookie\s*:\s*)[^\n\r]+/', '$1[REDACTED]', $output) ?? $output;
        $output = preg_replace('/(?i)(authorization\s*:\s*)[^\n\r]+/', '$1[REDACTED]', $output) ?? $output;

        if (strlen($output) > 4000) {
            return substr($output, 0, 4000)."\n...[truncated]";
        }

        return $output;
    }

    /**
     * @param  array<string, array{exit_code: int, result: array<string, mixed>, stdout: string, stderr: string}>  $results
     */
    private function assertControlledFailures(array $results): void
    {
        foreach ($results as $id => $entry) {
            if ((bool) ($entry['result']['succeeded'] ?? false)) {
                continue;
            }

            $this->assertArrayNotHasKey('exception', $entry['result'], sprintf(
                'Worker %s failed through an unhandled exception: %s',
                $id,
                (string) ($entry['result']['exception'] ?? '')
            ));
            $this->assertNotSame(0, (int) ($entry['result']['status'] ?? 0));
        }
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     */
    private function assertNoBindingOverlap($bookings): void
    {
        $intervals = $bookings
            ->filter(fn (Booking $booking): bool => Booking::isCapacityBindingStatus($booking->status))
            ->sortBy(fn (Booking $booking): string => (string) $booking->start_time)
            ->values();

        $previousEnd = null;
        foreach ($intervals as $booking) {
            $start = strtotime((string) $booking->start_time);
            $end = strtotime((string) $booking->end_time);

            $this->assertNotFalse($start);
            $this->assertNotFalse($end);

            if ($previousEnd !== null) {
                $this->assertGreaterThanOrEqual($previousEnd, $start, 'Adjacent bookings must not overlap.');
            }

            $previousEnd = $end;
        }
    }

    private function routePath(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : '/';
    }

    private function makeRunDirectory(string $scenario): string
    {
        $base = storage_path('framework/testing/mysql-concurrency');
        if (! is_dir($base) && ! mkdir($base, 0777, true) && ! is_dir($base)) {
            $this->fail('Unable to create MySQL concurrency run directory.');
        }

        $safeScenario = preg_replace('/[^A-Za-z0-9_-]/', '_', $scenario) ?? 'scenario';
        $directory = $base.DIRECTORY_SEPARATOR.date('YmdHis').'-'.$safeScenario.'-'.Str::random(8);
        if (! mkdir($directory, 0777, true)) {
            $this->fail('Unable to create scenario run directory.');
        }

        $this->runDirectories[] = $directory;

        return $directory;
    }

    private function repetitions(): int
    {
        $raw = getenv('IDLEMACH_CONCURRENCY_REPETITIONS');

        if ($raw === false || $raw === '') {
            return 2;
        }

        return max(1, min(5, (int) $raw));
    }

    private function openPdoConnection(): \PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $this->processEnvironment['DB_HOST'],
            $this->processEnvironment['DB_PORT'],
            $this->processEnvironment['DB_DATABASE']
        );

        $pdo = new \PDO(
            $dsn,
            $this->processEnvironment['DB_USERNAME'],
            $this->processEnvironment['DB_PASSWORD'],
            [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );

        $this->assertSame('idlemach_phase5_test', $pdo->query('SELECT DATABASE()')->fetchColumn());
        $this->assertSame('idlemach_tester@localhost', $pdo->query('SELECT CURRENT_USER()')->fetchColumn());

        return $pdo;
    }

    private function deleteHarnessRecords(): void
    {
        DB::table('notifications')->where('notifiable_type', User::class)->whereIn('notifiable_id', $this->userIds)->delete();
        $bookingIds = DB::table('bookings')
            ->whereIn('machine_id', $this->machineIds)
            ->pluck('id')
            ->all();

        if ($bookingIds !== []) {
            DB::table('booking_documents')->whereIn('booking_id', $bookingIds)->delete();
            DB::table('payments')->whereIn('booking_id', $bookingIds)->delete();
            DB::table('reviews')->whereIn('booking_id', $bookingIds)->delete();
            DB::table('bookings')->whereIn('id', $bookingIds)->delete();
        }

        DB::table('machine_availability_exceptions')->whereIn('machine_id', $this->machineIds)->delete();
        DB::table('machine_reserved_periods')->whereIn('machine_id', $this->machineIds)->delete();
        DB::table('machine_weekly_schedules')->whereIn('machine_id', $this->machineIds)->delete();
        DB::table('machine_images')->whereIn('machine_id', $this->machineIds)->delete();
        DB::table('machine_specifications')->whereIn('machine_id', $this->machineIds)->delete();
        DB::table('machines')->whereIn('id', $this->machineIds)->delete();

        if ($this->companyIds !== []) {
            DB::table('companies')->whereIn('id', $this->companyIds)->delete();
        }
        if ($this->userIds !== []) {
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
    }

    private function deleteDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($items as $item) {
            if ($item->isDir()) {
                rmdir($item->getPathname());

                continue;
            }

            unlink($item->getPathname());
        }

        rmdir($directory);
    }
}
