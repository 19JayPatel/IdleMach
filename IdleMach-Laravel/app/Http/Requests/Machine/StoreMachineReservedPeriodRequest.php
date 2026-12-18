<?php

namespace App\Http\Requests\Machine;

use App\Models\Machine;
use App\Models\MachineReservedPeriod;
use App\Models\User;
use App\Support\BookingTime;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class StoreMachineReservedPeriodRequest extends FormRequest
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

    public function authorize(): bool
    {
        $user = $this->user();
        $machine = $this->route('machine');

        if (! ($user instanceof User && $machine instanceof Machine && $user->can('manageRelatedRecords', $machine))) {
            abort(404, 'Machine not found.');
        }

        $period = $this->route('reservedPeriod');
        if ($period instanceof MachineReservedPeriod
            && (int) $period->machine_id !== (int) $machine->getKey()) {
            abort(404, 'Reserved period not found.');
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        $prepared = [];

        foreach (self::EDITABLE_FIELDS as $field) {
            if (! $this->exists($field)) {
                continue;
            }

            $value = $this->input($field);

            if (is_string($value)) {
                $value = trim($value);
            }

            if ($field === 'reason' && $value === '') {
                $value = null;
            }

            $prepared[$field] = $value;
        }

        if ($prepared !== []) {
            $this->merge($prepared);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reserved_date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:'.BookingTime::todayString()],
            'start_time' => ['bail', 'required', 'date_format:H:i'],
            'end_time' => ['bail', 'required', 'date_format:H:i'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reserved_date.required' => 'Select a reserved date.',
            'reserved_date.date_format' => 'The reserved date must be a valid date (YYYY-MM-DD).',
            'reserved_date.after_or_equal' => 'New reserved periods cannot be created in the past.',
            'start_time.required' => 'Enter a start time.',
            'start_time.date_format' => 'Start time must be a valid time (HH:MM).',
            'end_time.required' => 'Enter an end time.',
            'end_time.date_format' => 'End time must be a valid time (HH:MM).',
            'reason.max' => 'The reason may not be greater than 2000 characters.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $start = $this->input('start_time');
            $end = $this->input('end_time');

            if (! is_string($start) || ! is_string($end)) {
                return;
            }

            if (! preg_match('/^\d{2}:\d{2}$/', $start) || ! preg_match('/^\d{2}:\d{2}$/', $end)) {
                return;
            }

            $startMinutes = $this->toMinutes($start);
            $endMinutes = $this->toMinutes($end);

            if ($startMinutes === null) {
                $validator->errors()->add('start_time', 'Start time must be a valid time.');
                return;
            }

            if ($endMinutes === null) {
                $validator->errors()->add('end_time', 'End time must be a valid time.');
                return;
            }

            if ($endMinutes === $startMinutes) {
                $validator->errors()->add('end_time', 'End time must be later than start time. Equal start and end times are not allowed.');
                return;
            }

            if ($endMinutes < $startMinutes) {
                $validator->errors()->add('end_time', 'End time must be later than start time. Overnight reserved periods are not supported.');
            }
        });
    }

    private function toMinutes(string $time): ?int
    {
        if (preg_match('/^(\d{2}):(\d{2})$/', $time, $matches) !== 1) {
            return null;
        }

        $hour = (int) $matches[1];
        $minute = (int) $matches[2];

        if ($hour < 0 || $hour > 23 || $minute < 0 || $minute > 59) {
            return null;
        }

        return ($hour * 60) + $minute;
    }

    protected function failedValidation(Validator $validator): void
    {
        $machine = $this->route('machine');

        if ($machine instanceof Machine) {
            throw (new ValidationException($validator))
                ->errorBag($this->errorBagName())
                ->redirectTo(route('owner.availability', ['machine' => $machine->getKey()]));
        }

        parent::failedValidation($validator);
    }

    protected function errorBagName(): string
    {
        return 'reservedPeriodCreate';
    }
}
