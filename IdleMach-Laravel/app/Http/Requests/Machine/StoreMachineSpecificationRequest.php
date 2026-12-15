<?php

namespace App\Http\Requests\Machine;

use App\Models\Machine;
use App\Models\MachineSpecification;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StoreMachineSpecificationRequest extends FormRequest
{
    /**
     * @var list<string>
     */
    private const EDITABLE_FIELDS = [
        'specification_name',
        'specification_value',
        'unit',
    ];

    public function authorize(): bool
    {
        $user = $this->user();
        $machine = $this->route('machine');

        if (! ($user instanceof User && $machine instanceof Machine && $user->can('manageRelatedRecords', $machine))) {
            abort(404, 'Machine not found.');
        }

        $specification = $this->route('specification');

        if ($specification instanceof MachineSpecification
            && (int) $specification->machine_id !== (int) $machine->getKey()) {
            abort(404, 'Specification not found.');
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

            if ($field === 'unit' && $value === '') {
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
        $machine = $this->route('machine');
        $machineId = $machine instanceof Machine ? (int) $machine->getKey() : 0;
        $specification = $this->route('specification');
        $ignoreId = $specification instanceof MachineSpecification ? (int) $specification->getKey() : null;

        $uniqueName = Rule::unique('machine_specifications', 'specification_name')
            ->where(fn ($query) => $query->where('machine_id', $machineId));

        if ($ignoreId !== null) {
            $uniqueName->ignore($ignoreId);
        }

        return [
            'specification_name' => [
                'bail',
                'required',
                'string',
                'max:255',
                $uniqueName,
            ],
            'specification_value' => ['bail', 'required', 'string', 'max:255'],
            'unit' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'specification_name.required' => 'Enter the specification name.',
            'specification_name.string' => 'The specification name must be text.',
            'specification_name.max' => 'The specification name may not be greater than 255 characters.',
            'specification_name.unique' => 'This specification name has already been added for this machine.',
            'specification_value.required' => 'Enter the specification value.',
            'specification_value.string' => 'The specification value must be text.',
            'specification_value.max' => 'The specification value may not be greater than 255 characters.',
            'unit.string' => 'The unit must be text.',
            'unit.max' => 'The unit may not be greater than 255 characters.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        $machine = $this->route('machine');

        if ($machine instanceof Machine) {
            throw (new ValidationException($validator))
                ->errorBag($this->errorBagName())
                ->redirectTo(route('owner.machines.show', $machine));
        }

        parent::failedValidation($validator);
    }

    protected function errorBagName(): string
    {
        return 'specificationCreate';
    }
}
