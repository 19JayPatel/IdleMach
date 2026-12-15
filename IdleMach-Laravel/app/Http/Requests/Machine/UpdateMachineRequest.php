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
     * Ordinary machine updates do not accept image uploads. Use the dedicated
     * image management endpoints for existing-machine images.
     *
     * @return array<int, mixed>
     */
    protected function imageFieldRules(): array
    {
        return ['prohibited'];
    }

    /**
     * @return array<int, mixed>
     */
    protected function imageFileRules(): array
    {
        return ['prohibited'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'images.prohibited' => 'Images cannot be uploaded through machine detail updates. Use the image upload section on the machine details page.',
            'images.*.prohibited' => 'Images cannot be uploaded through machine detail updates. Use the image upload section on the machine details page.',
        ]);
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
