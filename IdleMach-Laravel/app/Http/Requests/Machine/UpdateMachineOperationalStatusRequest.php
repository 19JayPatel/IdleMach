<?php

namespace App\Http\Requests\Machine;

use App\Models\Machine;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UpdateMachineOperationalStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $machine = $this->route('machine');

        if (! ($user instanceof User && $machine instanceof Machine && $user->can('manageRelatedRecords', $machine))) {
            abort(404, 'Machine not found.');
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'operational_status' => ['bail', 'required', 'string', Rule::in([
                Machine::OPERATION_ACTIVE,
                Machine::OPERATION_INACTIVE,
            ])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'operational_status.required' => 'Select an operational status.',
            'operational_status.in' => 'The selected operational status is invalid.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        $machine = $this->route('machine');

        if ($machine instanceof Machine) {
            throw (new ValidationException($validator))
                ->errorBag('operationalStatus')
                ->redirectTo(route('owner.machines.show', $machine));
        }

        parent::failedValidation($validator);
    }
}
