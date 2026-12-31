<?php

namespace App\Http\Requests\Admin;

use App\Models\Machine;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class RejectMachineRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $machine = $this->route('machine');

        return $user instanceof User
            && $user->isActive()
            && $user->isAdmin()
            && $machine instanceof Machine;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'rejection_reason' => ['required', 'string', 'max:1000'],
            'return_search' => ['nullable', 'string', 'max:100'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw (new ValidationException($validator))
            ->errorBag('machineApproval')
            ->redirectTo($this->redirectUrl());
    }

    private function redirectUrl(): string
    {
        $machine = $this->route('machine');

        return route('admin.machine-approvals', array_filter([
            'machine' => $machine instanceof Machine ? $machine->getKey() : null,
            'search' => $this->input('return_search'),
        ], fn ($v) => $v !== null && $v !== ''));
    }
}
