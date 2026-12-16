<?php

namespace App\Http\Controllers;

use App\Http\Requests\Machine\StoreMachineReservedPeriodRequest;
use App\Http\Requests\Machine\UpdateMachineReservedPeriodRequest;
use App\Models\Booking;
use App\Models\Machine;
use App\Models\MachineReservedPeriod;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MachineReservedPeriodController extends Controller
{
    /**
     * @var list<string>
     */
    private const EDITABLE_FIELDS = [
        'reserved_date',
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

    public function store(StoreMachineReservedPeriodRequest $request, Machine $machine): RedirectResponse
    {
        $this->authorizeMachine($request, $machine);
        $validated = $request->validated();

        DB::transaction(function () use ($request, $machine, $validated): void {
            $lockedMachine = $this->lockMachine($request, $machine);

            $this->ensureNoOverlap($lockedMachine, $validated);
            $this->ensureNoBookingConflict($lockedMachine, $validated);

            $period = $lockedMachine->reservedPeriods()->make();
            $this->fillPeriod($period, $validated);
            // Server-controlled status. Existing schema default is 'active'.
            $period->forceFill(['status' => 'active']);
            $period->save();
        });

        return redirect()
            ->route('owner.availability', ['machine' => $machine->getKey()])
            ->with('reserved_period_status', 'Reserved period saved successfully.');
    }

    public function update(UpdateMachineReservedPeriodRequest $request, Machine $machine, MachineReservedPeriod $reservedPeriod): RedirectResponse
    {
        $this->authorizeMachine($request, $machine);
        $this->ensureBelongsToMachine($machine, $reservedPeriod);
        $validated = $request->validated();

        DB::transaction(function () use ($request, $machine, $reservedPeriod, $validated): void {
            $lockedMachine = $this->lockMachine($request, $machine);

            $lockedPeriod = $lockedMachine->reservedPeriods()
                ->whereKey($reservedPeriod->getKey())
                ->lockForUpdate()
                ->first();

            abort_unless($lockedPeriod instanceof MachineReservedPeriod, 404, 'Reserved period not found.');

            $this->ensureNoOverlap($lockedMachine, $validated, $lockedPeriod);
            $this->ensureNoBookingConflict($lockedMachine, $validated, $lockedPeriod);

            $this->fillPeriod($lockedPeriod, $validated);
            $lockedPeriod->save();
        });

        return redirect()
            ->route('owner.availability', ['machine' => $machine->getKey()])
            ->with('reserved_period_status', 'Reserved period updated successfully.');
    }

    public function destroy(Request $request, Machine $machine, MachineReservedPeriod $reservedPeriod): RedirectResponse
    {
        $this->authorizeMachine($request, $machine);
        $this->ensureBelongsToMachine($machine, $reservedPeriod);

        DB::transaction(function () use ($request, $machine, $reservedPeriod): void {
            $lockedMachine = $this->lockMachine($request, $machine);

            $lockedPeriod = $lockedMachine->reservedPeriods()
                ->whereKey($reservedPeriod->getKey())
                ->lockForUpdate()
                ->first();

            abort_unless($lockedPeriod instanceof MachineReservedPeriod, 404, 'Reserved period not found.');

            // The existing schema defines only 'active' and provides no approved
            // cancellation status value. Use permanent removal so no new status is
            // invented and no booking/payment records are touched.
            $lockedPeriod->delete();
        });

        return redirect()
            ->route('owner.availability', ['machine' => $machine->getKey()])
            ->with('reserved_period_status', 'Reserved period removed successfully.');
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

    private function ensureBelongsToMachine(Machine $machine, MachineReservedPeriod $reservedPeriod): void
    {
        abort_unless(
            (int) $reservedPeriod->machine_id === (int) $machine->getKey(),
            404,
            'Reserved period not found.'
        );
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function fillPeriod(MachineReservedPeriod $period, array $validated): void
    {
        foreach (self::EDITABLE_FIELDS as $field) {
            if (! array_key_exists($field, $validated)) {
                continue;
            }

            $value = $validated[$field];

            if (in_array($field, ['start_time', 'end_time'], true)) {
                $value = $this->normalizeTime($value);
            }

            $period->{$field} = $value;
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function ensureNoOverlap(Machine $machine, array $validated, ?MachineReservedPeriod $ignore = null): void
    {
        $date = $validated['reserved_date'] ?? null;
        $start = $this->normalizeTime($validated['start_time'] ?? null);
        $end = $this->normalizeTime($validated['end_time'] ?? null);

        if (! is_string($date) || $start === null || $end === null) {
            return;
        }

        $query = $machine->reservedPeriods()
            ->whereDate('reserved_date', $date)
            ->where('status', 'active')
            ->lockForUpdate();

        if ($ignore instanceof MachineReservedPeriod) {
            $query->whereKeyNot($ignore->getKey());
        }

        $conflict = $query->get(['id', 'start_time', 'end_time'])->first(function (MachineReservedPeriod $existing) use ($start, $end): bool {
            $existingStart = $this->normalizeTime($existing->start_time);
            $existingEnd = $this->normalizeTime($existing->end_time);

            if ($existingStart === null || $existingEnd === null) {
                return true;
            }

            // Half-open interval overlap: [start,end) overlaps when existingStart < end && existingEnd > start
            return $existingStart < $end && $existingEnd > $start;
        });

        if ($conflict instanceof MachineReservedPeriod) {
            throw ValidationException::withMessages([
                'start_time' => 'This reserved period overlaps an existing active reserved period for the selected date.',
            ])->errorBag($ignore instanceof MachineReservedPeriod ? 'reservedPeriodUpdate' : 'reservedPeriodCreate');
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function ensureNoBookingConflict(Machine $machine, array $validated, ?MachineReservedPeriod $ignore = null): void
    {
        $date = $validated['reserved_date'] ?? null;
        $start = $this->normalizeTime($validated['start_time'] ?? null);
        $end = $this->normalizeTime($validated['end_time'] ?? null);

        if (! is_string($date) || $start === null || $end === null) {
            return;
        }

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

            // If booking times are unknown, be conservative.
            if ($bookingStart === null || $bookingEnd === null || ($bookingStart < $end && $bookingEnd > $start)) {
                throw ValidationException::withMessages([
                    'reserved_date' => 'This reserved period conflicts with an existing booking commitment. Existing bookings are preserved; resolve the booking first or choose a different time.',
                ])->errorBag($ignore instanceof MachineReservedPeriod ? 'reservedPeriodUpdate' : 'reservedPeriodCreate');
            }
        }
    }

    private function isBindingBookingStatus(mixed $status): bool
    {
        if (! is_string($status) || $status === '') {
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
}
