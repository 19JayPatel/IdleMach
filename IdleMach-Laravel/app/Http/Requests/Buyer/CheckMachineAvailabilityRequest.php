<?php

namespace App\Http\Requests\Buyer;

use App\Support\BookingTime;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CheckMachineAvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->isBuyer() && $user->isActive();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'required_date' => is_string($this->input('required_date')) ? trim($this->input('required_date')) : $this->input('required_date'),
            'start_time' => is_string($this->input('start_time')) ? trim($this->input('start_time')) : $this->input('start_time'),
            'end_time' => is_string($this->input('end_time')) ? trim($this->input('end_time')) : $this->input('end_time'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $today = BookingTime::todayString();

        return [
            'required_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
        ];
    }

    public function messages(): array
    {
        return [
            'start_time.date_format' => 'Select a valid start time.',
            'end_time.date_format' => 'Select a valid end time.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $date = $this->input('required_date');
            $start = $this->input('start_time');
            if (! is_string($date) || ! is_string($start) || $validator->errors()->has('required_date') || $validator->errors()->has('start_time')) {
                return;
            }
            if (BookingTime::isPastStart($date, $start)) {
                $validator->errors()->add('start_time', 'The selected start time must not be in the past.');
            }
        });
    }
}
