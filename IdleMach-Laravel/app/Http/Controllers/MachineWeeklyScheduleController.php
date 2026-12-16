<?php

namespace App\Http\Controllers;

use App\Http\Requests\Machine\UpdateMachineWeeklyScheduleRequest;
use App\Models\Machine;
use App\Models\MachineWeeklySchedule;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MachineWeeklyScheduleController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $company = $user->company;

        $machines = $company
            ? $company->machines()
                ->orderBy('name')
                ->orderBy('id')
                ->get(['id', 'company_id', 'name', 'machine_code', 'approval_status', 'operational_status'])
            : collect();

        $selectedMachine = null;
        $scheduleByDay = $this->emptySchedule();
        $exceptions = collect();
        $reservedPeriods = collect();

        $requestedMachineId = $request->query('machine');
        $hasMachineParam = $request->query->has('machine');

        if ($machines->isNotEmpty()) {
            if ($hasMachineParam) {
                if (is_string($requestedMachineId) && ctype_digit($requestedMachineId)) {
                    $selectedMachine = $machines->firstWhere('id', (int) $requestedMachineId);
                }

                if (! $selectedMachine instanceof Machine) {
                    abort(404, 'Machine not found.');
                }
            } else {
                $selectedMachine = $machines->first();
            }
        } elseif ($hasMachineParam) {
            // No owned machines to select; an explicit machine selection is not accessible.
            abort(404, 'Machine not found.');
        }

        if ($selectedMachine instanceof Machine) {
            $this->authorizeMachine($user, $selectedMachine);

            $exceptions = $selectedMachine->availabilityExceptions()
                ->orderByDesc('exception_date')
                ->orderBy('id')
                ->get();

            $reservedPeriods = $selectedMachine->reservedPeriods()
                ->orderByDesc('reserved_date')
                ->orderBy('start_time')
                ->orderBy('id')
                ->get();

            $existing = $selectedMachine->weeklySchedules()
                ->orderBy('day_of_week')
                ->orderBy('id')
                ->get();

            $grouped = $existing->groupBy('day_of_week');
            foreach (MachineWeeklySchedule::DAY_NAMES as $day => $name) {
                $records = $grouped->get($day, collect());
                if ($records->count() === 1) {
                    $record = $records->first();
                    if ($record instanceof MachineWeeklySchedule) {
                        $scheduleByDay[$day] = [
                            'is_available' => (bool) $record->is_active,
                            'start_time' => $this->formatTime($record->start_time),
                            'end_time' => $this->formatTime($record->end_time),
                        ];
                    }
                } elseif ($records->count() > 1) {
                    // Multiple periods exist for this day (legacy/unsupported by this UI).
                    // Show the first active period as a conservative display but the update will be blocked.
                    $active = $records->firstWhere('is_active', true) ?? $records->first();
                    if ($active instanceof MachineWeeklySchedule) {
                        $scheduleByDay[$day] = [
                            'is_available' => (bool) $active->is_active,
                            'start_time' => $this->formatTime($active->start_time),
                            'end_time' => $this->formatTime($active->end_time),
                        ];
                    }
                    $scheduleByDay[$day]['has_multiple_periods'] = true;
                }
            }
        }

        return view('owner.availability', [
            'machines' => $machines,
            'selectedMachine' => $selectedMachine,
            'scheduleByDay' => $scheduleByDay,
            'dayNames' => MachineWeeklySchedule::DAY_NAMES,
            'exceptions' => $exceptions,
            'reservedPeriods' => $reservedPeriods,
        ]);
    }

    public function update(UpdateMachineWeeklyScheduleRequest $request, Machine $machine): RedirectResponse
    {
        $this->authorizeMachine($request->user(), $machine);

        $validated = $request->validated();
        $scheduleInput = $validated['schedule'];

        DB::transaction(function () use ($request, $machine, $scheduleInput): void {
            $lockedMachine = Machine::whereKey($machine->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorizeMachine($request->user(), $lockedMachine);

            $existing = $lockedMachine->weeklySchedules()
                ->lockForUpdate()
                ->get()
                ->groupBy('day_of_week');

            foreach (MachineWeeklySchedule::DAY_NAMES as $day => $name) {
                $records = $existing->get($day, collect());
                if ($records->count() > 1) {
                    throw ValidationException::withMessages([
                        'schedule' => $name.' already has multiple availability periods, which cannot be safely edited from this weekly schedule form. No changes were saved.',
                    ]);
                }

                $entry = $scheduleInput[$day] ?? $scheduleInput[(string) $day] ?? null;
                if (! is_array($entry)) {
                    continue;
                }

                $rawAvailable = $entry['is_available'] ?? false;
                $isAvailable = $rawAvailable === true || $rawAvailable === 1 || $rawAvailable === '1' || $rawAvailable === 'true';

                $startTime = $isAvailable ? $this->normalizeTime($entry['start_time'] ?? null) : null;
                $endTime = $isAvailable ? $this->normalizeTime($entry['end_time'] ?? null) : null;

                /** @var MachineWeeklySchedule|null $record */
                $record = $records->first();

                if (! $record instanceof MachineWeeklySchedule) {
                    $record = $lockedMachine->weeklySchedules()->make();
                    $record->day_of_week = $day;
                }

                // Store unavailable days as inactive rows with 00:00:00/00:00:00
                // because start_time/end_time are non-nullable in the existing schema.
                $record->forceFill([
                    'start_time' => $startTime ?? '00:00:00',
                    'end_time' => $endTime ?? '00:00:00',
                    'is_active' => $isAvailable,
                ]);
                $record->save();
            }
        });

        return redirect()
            ->route('owner.availability', ['machine' => $machine->getKey()])
            ->with('availability_status', 'Weekly availability saved successfully.');
    }

    /**
     * @return array<int, array{is_available: bool, start_time: string, end_time: string}>
     */
    private function emptySchedule(): array
    {
        $schedule = [];

        foreach (array_keys(MachineWeeklySchedule::DAY_NAMES) as $day) {
            $schedule[$day] = [
                'is_available' => false,
                'start_time' => '',
                'end_time' => '',
            ];
        }

        return $schedule;
    }

    private function authorizeMachine(mixed $user, Machine $machine): void
    {
        abort_unless(
            $user instanceof User && $user->can('manageRelatedRecords', $machine),
            404,
            'Machine not found.'
        );
    }

    private function formatTime(mixed $value): string
    {
        if (! is_string($value) || $value === '') {
            return '';
        }

        if (preg_match('/^(\d{2}:\d{2})/', $value, $matches)) {
            return $matches[1];
        }

        return $value;
    }

    private function normalizeTime(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        if (preg_match('/^(\d{2}):(\d{2})(?::(\d{2}))?$/', $value, $matches)) {
            $seconds = $matches[3] ?? '00';
            return $matches[1].':'.$matches[2].':'.$seconds;
        }

        return null;
    }
}
