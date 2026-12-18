<?php

namespace App\Http\Requests\Machine;

use App\Models\Machine;
use App\Models\MachineAvailabilityException;
use App\Models\User;
use App\Support\BookingTime;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StoreMachineAvailabilityExceptionRequest extends FormRequest
{
    /**
     * @var list<string>
     */
    public const TYPES = ['closed', 'replace_hours', 'additional_hours', 'unavailable_period'];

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

    public function authorize(): bool
    {
        $user = $this->user();
        $machine = $this->route('machine');

        if (! ($user instanceof User && $machine instanceof Machine && $user->can('manageRelatedRecords', $machine))) {
            abort(404, 'Machine not found.');
        }

        $exception = $this->route('exception');
        if ($exception instanceof MachineAvailabilityException
            && (int) $exception->machine_id !== (int) $machine->getKey()) {
            abort(404, 'Availability exception not found.');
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

            if (in_array($field, ['start_time', 'end_time', 'reason'], true) && $value === '') {
                $value = null;
            }

            if ($field === 'exception_type' && is_string($value)) {
                $value = strtolower($value);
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
        $type = $this->input('exception_type');
        $requiresTimes = is_string($type) && $type !== 'closed';

        return [
            'exception_date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:'.BookingTime::todayString()],
            'exception_type' => ['bail', 'required', 'string', Rule::in(self::TYPES)],
            'start_time' => [
                'bail',
                'nullable',
                'date_format:H:i',
                Rule::requiredIf($requiresTimes),
                Rule::prohibitedIf($type === 'closed'),
            ],
            'end_time' => [
                'bail',
                'nullable',
                'date_format:H:i',
                Rule::requiredIf($requiresTimes),
                Rule::prohibitedIf($type === 'closed'),
            ],
            'reason' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'exception_date.required' => 'Select an exception date.',
            'exception_date.date_format' => 'The exception date must be a valid date (YYYY-MM-DD).',
            'exception_date.after_or_equal' => 'New exceptions cannot be created in the past.',
            'exception_type.required' => 'Select an exception type.',
            'exception_type.in' => 'The selected exception type is invalid.',
            'start_time.required' => 'Start time is required for this exception type.',
            'start_time.date_format' => 'Start time must be a valid time (HH:MM).',
            'start_time.prohibited' => 'Start time must not be provided for a closed/full-day exception.',
            'end_time.required' => 'End time is required for this exception type.',
            'end_time.date_format' => 'End time must be a valid time (HH:MM).',
            'end_time.prohibited' => 'End time must not be provided for a closed/full-day exception.',
            'reason.max' => 'The reason may not be greater than 2000 characters.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $type = $this->input('exception_type');
            if (! is_string($type) || $type === 'closed') {
                return;
            }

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
                $validator->errors()->add('end_time', 'End time must be later than start time. Overnight exceptions are not supported.');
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
        return 'availabilityExceptionCreate';
    }
}
