<?php

namespace App\Http\Requests\Machine;

use App\Models\Machine;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\ValidationException;

class UpdateMachineRequest extends StoreMachineRequest
{
    /**
     * Only the owner of this machine may submit an update.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        $machine = $this->route('machine');

        if (! ($user instanceof User && $machine instanceof Machine && $user->can('update', $machine))) {
            // Do not reveal whether another company's machine exists.
            abort(404, 'Machine not found.');
        }

        return true;
    }

    /**
     * Return to the edit screen so the submitted values stay visible.
     */
    protected function failedValidation(Validator $validator): void
    {
        $machine = $this->route('machine');
        $redirectTo = $machine instanceof Machine
            ? route('owner.machines.edit', $machine)
            : route('owner.machines');

        throw (new ValidationException($validator))
            ->redirectTo($redirectTo);
    }
}
