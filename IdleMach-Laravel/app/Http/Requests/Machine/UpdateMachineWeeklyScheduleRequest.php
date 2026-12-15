<?php

namespace App\Http\Requests\Machine;

use App\Models\Machine;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class UpdateMachineWeeklyScheduleRequest extends FormRequest
{
    /**
     * @var array<int, string>
     */
    public const DAY_NAMES = [
        1 => 'Monday',
        2 => 'Tuesday',
        3 => 'Wednesday',
        4 => 'Thursday',
        5 => 'Friday',
        6 => 'Saturday',
        7 => 'Sunday',
    ];

    public function authorize(): bool
    {
        $user = $this->user();
        $machine = $this->route('machine');

        if (! ($user instanceof User && $machine instanceof Machine && $user->can('manageRelatedRecords', $machine))) {
            abort(404, 'Machine not found.');
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        $schedule = $this->input('schedule');

        if (! is_array($schedule)) {
            return;
        }

        $normalized = [];

        foreach ($schedule as $day => $entry) {
            if (! is_array($entry)) {
                $normalized[$day] = $entry;
                continue;
            }

            $row = [];
            foreach ($entry as $key => $value) {
                if (is_string($value)) {
                    $value = trim($value);
                }

                if (in_array($key, ['start_time', 'end_time'], true) && $value === '') {
                    $value = null;
                }

                $row[$key] = $value;
            }

            $normalized[$day] = $row;
        }

        $this->merge(['schedule' => $normalized]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'schedule' => ['required', 'array', 'size:7'],
            'schedule.*' => ['required', 'array'],
            'schedule.*.is_available' => ['required', 'boolean'],
            'schedule.*.start_time' => [
                'nullable',
                'date_format:H:i',
                'required_if:schedule.*.is_available,1,true',
            ],
            'schedule.*.end_time' => [
                'nullable',
                'date_format:H:i',
                'required_if:schedule.*.is_available,1,true',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'schedule.required' => 'The weekly schedule is required.',
            'schedule.array' => 'The weekly schedule format is invalid.',
            'schedule.size' => 'The weekly schedule must include all seven days.',
            'schedule.*.required' => 'Each day schedule entry is required.',
            'schedule.*.array' => 'Each day schedule entry must be valid.',
            'schedule.*.is_available.required' => 'Select whether this day is available.',
            'schedule.*.is_available.boolean' => 'The availability value for this day is invalid.',
            'schedule.*.start_time.required_if' => 'Start time is required when the day is available.',
            'schedule.*.start_time.date_format' => 'Start time must be a valid time (HH:MM).',
            'schedule.*.end_time.required_if' => 'End time is required when the day is available.',
            'schedule.*.end_time.date_format' => 'End time must be a valid time (HH:MM).',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $schedule = $this->input('schedule');

            if (! is_array($schedule)) {
                return;
            }

            $expectedDays = array_keys(self::DAY_NAMES);
            $actualDays = [];

            foreach (array_keys($schedule) as $key) {
                if (is_int($key) || (is_string($key) && ctype_digit($key))) {
                    $actualDays[] = (int) $key;
                } else {
                    $actualDays[] = $key;
                }
            }

            foreach ($actualDays as $day) {
                if (! is_int($day) || ! in_array($day, $expectedDays, true)) {
                    $validator->errors()->add('schedule', 'The weekly schedule contains an invalid day.');
                    break;
                }
            }

            $validActualDays = array_values(array_filter($actualDays, fn ($day): bool => is_int($day) && in_array($day, $expectedDays, true)));
            $missingDays = array_values(array_diff($expectedDays, $validActualDays));

            if ($missingDays !== [] && ! $validator->errors()->has('schedule')) {
                $validator->errors()->add('schedule', 'The weekly schedule must include all seven days.');
            }

            $duplicates = array_diff_assoc($validActualDays, array_unique($validActualDays));
            if ($duplicates !== [] && ! $validator->errors()->has('schedule')) {
                $validator->errors()->add('schedule', 'The weekly schedule contains duplicate day entries.');
            }

            foreach (self::DAY_NAMES as $day => $name) {
                if (! array_key_exists($day, $schedule) && ! array_key_exists((string) $day, $schedule)) {
                    continue;
                }

                $entry = $schedule[$day] ?? $schedule[(string) $day] ?? null;
                if (! is_array($entry)) {
                    continue;
                }

                $rawAvailable = $entry['is_available'] ?? null;
                $available = $rawAvailable === true || $rawAvailable === 1 || $rawAvailable === '1' || $rawAvailable === 'true';

                if (! $available) {
                    continue;
                }

                $start = $entry['start_time'] ?? null;
                $end = $entry['end_time'] ?? null;

                if (! is_string($start) || ! is_string($end)) {
                    continue;
                }

                if (! preg_match('/^\d{2}:\d{2}$/', $start) || ! preg_match('/^\d{2}:\d{2}$/', $end)) {
                    continue;
                }

                $startMinutes = $this->toMinutes($start);
                $endMinutes = $this->toMinutes($end);

                if ($startMinutes === null) {
                    $validator->errors()->add("schedule.$day.start_time", $name.' start time must be a valid time.');
                    continue;
                }

                if ($endMinutes === null) {
                    $validator->errors()->add("schedule.$day.end_time", $name.' end time must be a valid time.');
                    continue;
                }

                if ($endMinutes === $startMinutes) {
                    $validator->errors()->add("schedule.$day.end_time", $name.' end time must be later than the start time. Equal start and end times are not allowed.');
                    continue;
                }

                if ($endMinutes < $startMinutes) {
                    $validator->errors()->add("schedule.$day.end_time", $name.' end time must be later than the start time. Overnight availability is not supported.');
                }
            }
        });
    }

    private function toMinutes(string $time): ?int
    {
        if (! preg_match('/^(\d{2}):(\d{2})$/', $time, $matches)) {
            return null;
        }

        $hour = (int) $matches[1];
        $minute = (int) $matches[2];

        if ($hour < 0 || $hour > 23 || $minute < 0 || $minute > 59) {
            return null;
        }

        return ($hour * 60) + $minute;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [];

        foreach (self::DAY_NAMES as $day => $name) {
            $attributes["schedule.$day.is_available"] = strtolower($name).' availability';
            $attributes["schedule.$day.start_time"] = $name.' start time';
            $attributes["schedule.$day.end_time"] = $name.' end time';
        }

        return $attributes;
    }

    protected function failedValidation(Validator $validator): void
    {
        $machine = $this->route('machine');
        $redirectTo = $machine instanceof Machine
            ? route('owner.availability', ['machine' => $machine->getKey()])
            : route('owner.availability');

        throw (new ValidationException($validator))
            ->redirectTo($redirectTo);
    }
}
