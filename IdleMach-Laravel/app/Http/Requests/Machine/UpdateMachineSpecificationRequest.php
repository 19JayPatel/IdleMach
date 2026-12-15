<?php

namespace App\Http\Requests\Machine;

class UpdateMachineSpecificationRequest extends StoreMachineSpecificationRequest
{
    protected function errorBagName(): string
    {
        return 'specificationUpdate';
    }
}
