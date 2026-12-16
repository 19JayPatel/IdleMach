<?php

namespace App\Http\Requests\Machine;

class UpdateMachineReservedPeriodRequest extends StoreMachineReservedPeriodRequest
{
    protected function errorBagName(): string
    {
        return 'reservedPeriodUpdate';
    }
}
