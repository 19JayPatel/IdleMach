<?php

namespace App\Http\Controllers;

use App\Http\Requests\Machine\StoreMachineAvailabilityExceptionRequest;
use App\Http\Requests\Machine\UpdateMachineAvailabilityExceptionRequest;
use App\Models\Machine;
use App\Models\MachineAvailabilityException;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MachineAvailabilityExceptionController extends Controller
{
    /**
     * @var list<string>
     */
    private const EDITABLE_FIELDS = [
        'exception_date',
        'exception_type',
        'start_time',
        'end_time',
        'reason',
    ];

    /**
     * Booking statuses that reserve capacity in the project workflow.
     *
     * `pending` and `completed` are retained conservatively because the source
     * requirements leave their exact capacity treatment open. Rejected and
     * cancelled bookings are explicitly terminal.
     *
     * @var list<string>
     */
    private const BINDING_BOOKING_STATUSES = [
        'pending',
        'accepted',
        'payment_pending',
        'confirmed',
        'in_progress',
        'completed',
    ];

    /** @var list<string> */
    private const NON_BINDING_BOOKING_STATUSES = ['rejected', 'cancelled'];

    public function store(StoreMachineAvailabilityExceptionRequest $request, Machine $machine): RedirectResponse
    {
        $this->authorizeMachine($request, $machine);
        $validated = $request->validated();

        DB::transaction(function () use ($request, $machine, $validated): void {
            $lockedMachine = $this->lockMachine($request, $machine);

            $this->ensureNoDateConflict($lockedMachine, $validated['exception_date']);
            $this->ensureBindingBookingsRemainAvailable(
                $lockedMachine,
                $validated['exception_date'],
                $this->exceptionStateFromValidated($validated),
                'availabilityExceptionCreate'
            );

            $exception = $lockedMachine->availabilityExceptions()->make();
            $this->fillException($exception, $validated);
            $exception->save();
        });

        return redirect()
            ->route('owner.availability', ['machine' => $machine->getKey()])
            ->with('availability_exception_status', 'Availability exception saved successfully.');
    }

    public function update(UpdateMachineAvailabilityExceptionRequest $request, Machine $machine, MachineAvailabilityException $exception): RedirectResponse
    {
        $this->authorizeMachine($request, $machine);
        $this->ensureBelongsToMachine($machine, $exception);
        $validated = $request->validated();

        DB::transaction(function () use ($request, $machine, $exception, $validated): void {
            $lockedMachine = $this->lockMachine($request, $machine);

            $lockedException = $lockedMachine->availabilityExceptions()
                ->whereKey($exception->getKey())
                ->lockForUpdate()
                ->first();

            abort_unless($lockedException instanceof MachineAvailabilityException, 404, 'Availability exception not found.');

            $originalDate = $lockedException->exception_date?->toDateString();
            $destinationDate = $validated['exception_date'];

            $this->ensureNoDateConflict($lockedMachine, $destinationDate, $lockedException);

            $newState = $this->exceptionStateFromValidated($validated);
            $dates = array_values(array_unique(array_filter([
                $originalDate,
                $destinationDate,
            ], is_string(...))));

            foreach ($dates as $date) {
                // The source date loses the exception when it is moved; the
                // destination date gains the replacement state. When the date
                // is unchanged, only the replacement state is evaluated.
                $finalState = $date === $destinationDate ? $newState : null;

                $this->ensureBindingBookingsRemainAvailable(
                    $lockedMachine,
                    $date,
                    $finalState,
                    'availabilityExceptionUpdate'
                );
            }

            $this->fillException($lockedException, $validated);
            $lockedException->save();
        });

        return redirect()
            ->route('owner.availability', ['machine' => $machine->getKey()])
            ->with('availability_exception_status', 'Availability exception updated successfully.');
    }

    public function destroy(Request $request, Machine $machine, MachineAvailabilityException $exception): RedirectResponse
    {
        $this->authorizeMachine($request, $machine);
        $this->ensureBelongsToMachine($machine, $exception);

        DB::transaction(function () use ($request, $machine, $exception): void {
            $lockedMachine = $this->lockMachine($request, $machine);

            $lockedException = $lockedMachine->availabilityExceptions()
                ->whereKey($exception->getKey())
                ->lockForUpdate()
                ->first();

            abort_unless($lockedException instanceof MachineAvailabilityException, 404, 'Availability exception not found.');

            $date = $lockedException->exception_date?->toDateString();

            // Removing an exception can remove availability that an existing
            // booking relies on (for example, additional/replacement hours).
            if (is_string($date)) {
                $this->ensureBindingBookingsRemainAvailable(
                    $lockedMachine,
                    $date,
                    null,
                    'availabilityExceptionDelete'
                );
            }

            $lockedException->delete();
        });

        return redirect()
            ->route('owner.availability', ['machine' => $machine->getKey()])
            ->with('availability_exception_status', 'Availability exception deleted successfully.');
    }

    private function authorizeMachine(Request $request, Machine $machine): void
    {
        $user = $request->user();

        abort_unless(
            $user instanceof User && $user->can('manageRelatedRecords', $machine),
            404,
            'Machine not found.'
        );
    }

    private function lockMachine(Request $request, Machine $machine): Machine
    {
        $lockedMachine = Machine::whereKey($machine->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        $this->authorizeMachine($request, $lockedMachine);

        return $lockedMachine;
    }

    private function ensureBelongsToMachine(Machine $machine, MachineAvailabilityException $exception): void
    {
        abort_unless(
            (int) $exception->machine_id === (int) $machine->getKey(),
            404,
            'Availability exception not found.'
        );
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function fillException(MachineAvailabilityException $exception, array $validated): void
    {
        foreach (self::EDITABLE_FIELDS as $field) {
            if (! array_key_exists($field, $validated)) {
                continue;
            }

            $value = $validated[$field];

            if (in_array($field, ['start_time', 'end_time'], true)) {
                $value = $this->normalizeTime($value);
            }

            $exception->{$field} = $value;
        }
    }

    private function ensureNoDateConflict(Machine $machine, string $date, ?MachineAvailabilityException $ignore = null): void
    {
        $query = $machine->availabilityExceptions()->whereDate('exception_date', $date);

        if ($ignore instanceof MachineAvailabilityException) {
            $query->whereKeyNot($ignore->getKey());
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'exception_date' => 'An availability exception already exists for this machine on the selected date.',
            ])->errorBag($ignore instanceof MachineAvailabilityException ? 'availabilityExceptionUpdate' : 'availabilityExceptionCreate');
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{exception_type: string, start_time: string|null, end_time: string|null}
     */
    private function exceptionStateFromValidated(array $validated): array
    {
        return [
            'exception_type' => (string) ($validated['exception_type'] ?? ''),
            'start_time' => $this->normalizeTime($validated['start_time'] ?? null),
            'end_time' => $this->normalizeTime($validated['end_time'] ?? null),
        ];
    }

    /**
     * Authoritative post-lock check: every binding booking on an affected date
     * must still be fully available in the prospective weekly/exception/reserved
     * state. This prevents delete, reduce, move and type-change operations from
     * invalidating an existing commitment.
     *
     * @param  array{exception_type: string, start_time: string|null, end_time: string|null}|null  $finalException
     */
    private function ensureBindingBookingsRemainAvailable(
        Machine $machine,
        string $date,
        ?array $finalException,
        string $errorBag
    ): void {
        $bookings = $machine->bookings()
            ->whereDate('required_date', $date)
            ->lockForUpdate()
            ->get(['id', 'status', 'start_time', 'end_time']);

        foreach ($bookings as $booking) {
            if (! $this->isBindingBookingStatus($booking->status)) {
                continue;
            }

            $bookingStart = $this->normalizeTime($booking->start_time);
            $bookingEnd = $this->normalizeTime($booking->end_time);

            if ($bookingStart === null || $bookingEnd === null || $bookingStart >= $bookingEnd) {
                throw ValidationException::withMessages([
                    'exception_date' => 'An existing binding booking on '.$date.' has unusable time values; the availability change was not saved.',
                ])->errorBag($errorBag);
            }

            if (! $this->bookingFullyAvailable($machine, $date, $bookingStart, $bookingEnd, $finalException)) {
                throw ValidationException::withMessages([
                    'exception_date' => 'This change would remove availability for an existing binding booking on '.$date.'. The booking was preserved and the exception was not changed.',
                ])->errorBag($errorBag);
            }
        }
    }

    /**
     * @param  array{exception_type: string, start_time: string|null, end_time: string|null}|null  $finalException
     */
    private function bookingFullyAvailable(
        Machine $machine,
        string $date,
        string $bookingStart,
        string $bookingEnd,
        ?array $finalException
    ): bool {
        // Keep distinct weekly periods separate. Merging them would invent
        // continuity across any gap between two schedule rows.
        $available = $this->weeklyIntervals($machine, $date);

        if ($finalException !== null) {
            $type = $finalException['exception_type'] ?? '';
            $start = $this->normalizeTime($finalException['start_time'] ?? null);
            $end = $this->normalizeTime($finalException['end_time'] ?? null);
            $interval = ($start !== null && $end !== null && $start < $end)
                ? [[$this->toSeconds($start), $this->toSeconds($end)]]
                : [];

            $available = match ($type) {
                MachineAvailabilityException::TYPE_CLOSED => [],
                MachineAvailabilityException::TYPE_REPLACE_HOURS => $interval,
                MachineAvailabilityException::TYPE_ADDITIONAL_HOURS => $this->mergeIntervals(array_merge($available, $interval)),
                MachineAvailabilityException::TYPE_UNAVAILABLE_PERIOD => $interval === []
                    ? []
                    : $this->subtractIntervals($available, $interval[0][0], $interval[0][1]),
                // An unrecognised type is treated conservatively as unavailable.
                default => [],
            };
        }

        foreach ($this->reservedIntervals($machine, $date) as [$reservedStart, $reservedEnd]) {
            $available = $this->subtractIntervals($available, $reservedStart, $reservedEnd);
        }

        $bookingStartSeconds = $this->toSeconds($bookingStart);
        $bookingEndSeconds = $this->toSeconds($bookingEnd);

        if ($bookingStartSeconds === null || $bookingEndSeconds === null) {
            return false;
        }

        foreach ($available as [$start, $end]) {
            if ($start <= $bookingStartSeconds && $end >= $bookingEndSeconds) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array{0: int, 1: int}> */
    private function weeklyIntervals(Machine $machine, string $date): array
    {
        $dayOfWeek = Carbon::parse($date)->dayOfWeekIso;

        $records = $machine->weeklySchedules()
            ->where('day_of_week', $dayOfWeek)
            ->where('is_active', true)
            ->lockForUpdate()
            ->get(['start_time', 'end_time']);

        $intervals = [];

        foreach ($records as $record) {
            $start = $this->normalizeTime($record->start_time);
            $end = $this->normalizeTime($record->end_time);

            if ($start === null || $end === null || $start >= $end) {
                continue;
            }

            $startSeconds = $this->toSeconds($start);
            $endSeconds = $this->toSeconds($end);

            if ($startSeconds !== null && $endSeconds !== null) {
                $intervals[] = [$startSeconds, $endSeconds];
            }
        }

        return $intervals;
    }

    /** @return list<array{0: int, 1: int}> */
    private function reservedIntervals(Machine $machine, string $date): array
    {
        $records = $machine->reservedPeriods()
            ->whereDate('reserved_date', $date)
            ->where('status', 'active')
            ->lockForUpdate()
            ->get(['start_time', 'end_time']);

        $intervals = [];

        foreach ($records as $record) {
            $start = $this->normalizeTime($record->start_time);
            $end = $this->normalizeTime($record->end_time);

            if ($start === null || $end === null || $start >= $end) {
                continue;
            }

            $startSeconds = $this->toSeconds($start);
            $endSeconds = $this->toSeconds($end);

            if ($startSeconds !== null && $endSeconds !== null) {
                $intervals[] = [$startSeconds, $endSeconds];
            }
        }

        return $this->mergeIntervals($intervals);
    }

    /**
     * @param  list<array{0: int, 1: int}>  $intervals
     * @return list<array{0: int, 1: int}>
     */
    private function mergeIntervals(array $intervals): array
    {
        usort($intervals, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        $merged = [];

        foreach ($intervals as [$start, $end]) {
            if ($end <= $start) {
                continue;
            }

            if ($merged === [] || $start > $merged[array_key_last($merged)][1]) {
                $merged[] = [$start, $end];
                continue;
            }

            $last = array_key_last($merged);
            $merged[$last][1] = max($merged[$last][1], $end);
        }

        return $merged;
    }

    /**
     * @param  list<array{0: int, 1: int}>  $intervals
     * @return list<array{0: int, 1: int}>
     */
    private function subtractIntervals(array $intervals, int $cutStart, int $cutEnd): array
    {
        if ($cutEnd <= $cutStart) {
            return $this->mergeIntervals($intervals);
        }

        $remaining = [];

        foreach ($intervals as [$start, $end]) {
            if ($cutEnd <= $start || $cutStart >= $end) {
                $remaining[] = [$start, $end];
                continue;
            }

            if ($cutStart > $start) {
                $remaining[] = [$start, $cutStart];
            }

            if ($cutEnd < $end) {
                $remaining[] = [$cutEnd, $end];
            }
        }

        return $this->mergeIntervals($remaining);
    }

    private function isBindingBookingStatus(mixed $status): bool
    {
        if (! is_string($status) || $status === '') {
            // Unknown status is treated conservatively as binding.
            return true;
        }

        $normalized = strtolower(trim($status));

        if (in_array($normalized, self::NON_BINDING_BOOKING_STATUSES, true)) {
            return false;
        }

        if (! in_array($normalized, self::BINDING_BOOKING_STATUSES, true)) {
            // Undefined statuses are not assumed to be non-binding.
            return true;
        }

        return true;
    }

    private function normalizeTime(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        if (preg_match('/^(\d{2}):(\d{2})(?::(\d{2}))?$/', $value, $matches) !== 1) {
            return null;
        }

        $hour = (int) $matches[1];
        $minute = (int) $matches[2];
        $second = (int) ($matches[3] ?? '00');

        if ($hour < 0 || $hour > 23 || $minute < 0 || $minute > 59 || $second < 0 || $second > 59) {
            return null;
        }

        return sprintf('%02d:%02d:%02d', $hour, $minute, $second);
    }

    private function toSeconds(string $time): ?int
    {
        if (preg_match('/^(\d{2}):(\d{2}):(\d{2})$/', $time, $matches) !== 1) {
            return null;
        }

        $hour = (int) $matches[1];
        $minute = (int) $matches[2];
        $second = (int) $matches[3];

        if ($hour > 23 || $minute > 59 || $second > 59) {
            return null;
        }

        return ($hour * 3600) + ($minute * 60) + $second;
    }
}
