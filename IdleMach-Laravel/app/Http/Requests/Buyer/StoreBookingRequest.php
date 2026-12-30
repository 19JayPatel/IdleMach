<?php

namespace App\Http\Requests\Buyer;

use App\Support\BookingTime;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreBookingRequest extends FormRequest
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
            'work_description' => is_string($this->input('work_description')) ? trim($this->input('work_description')) : $this->input('work_description'),
            'material' => is_string($this->input('material')) ? trim($this->input('material')) : $this->input('material'),
            'special_requirements' => is_string($this->input('special_requirements')) ? trim($this->input('special_requirements')) : $this->input('special_requirements'),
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
            'work_description' => ['required', 'string', 'max:5000'],
            'material' => ['nullable', 'string', 'max:255'],
            'quantity' => ['nullable', 'numeric', 'min:0.01', 'max:99999999.99'],
            'special_requirements' => ['nullable', 'string', 'max:5000'],
            'documents' => ['nullable', 'array', 'list', 'max:3'],
            'documents.*' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:5120'],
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

            // Past-start checks use the booked business timezone, not the UTC
            // application timezone used for system timestamps.
            if (BookingTime::isPastStart($date, $start)) {
                $validator->errors()->add('start_time', 'The selected start time must not be in the past.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required_date.required' => 'Select a booking date.',
            'required_date.date_format' => 'Select a valid booking date.',
            'required_date.after_or_equal' => 'Booking date cannot be in the past.',
            'start_time.required' => 'Select a start time.',
            'start_time.date_format' => 'Start time must be a valid time.',
            'end_time.required' => 'Select an end time.',
            'end_time.date_format' => 'End time must be a valid time.',
            'end_time.after' => 'End time must be after start time.',
            'work_description.required' => 'Enter the work description.',
        ];
    }
}
