<?php

namespace App\Http\Requests\Machine;

class UpdateMachineAvailabilityExceptionRequest extends StoreMachineAvailabilityExceptionRequest
{
    protected function errorBagName(): string
    {
        return 'availabilityExceptionUpdate';
    }
}
