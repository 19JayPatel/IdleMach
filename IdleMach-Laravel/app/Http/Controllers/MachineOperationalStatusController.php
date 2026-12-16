<?php

namespace App\Http\Controllers;

use App\Http\Requests\Machine\UpdateMachineOperationalStatusRequest;
use App\Models\Machine;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MachineOperationalStatusController extends Controller
{
    public function update(UpdateMachineOperationalStatusRequest $request, Machine $machine): RedirectResponse
    {
        $this->authorizeMachine($request, $machine);
        $newStatus = (string) $request->validated('operational_status');

        DB::transaction(function () use ($request, $machine, $newStatus): void {
            $lockedMachine = Machine::whereKey($machine->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorizeMachine($request, $lockedMachine);

            $current = (string) $lockedMachine->operational_status;

            // Repeated requests are safe; no write is needed.
            if ($current === $newStatus) {
                return;
            }

            if ($newStatus === Machine::OPERATION_ACTIVE) {
                // Owners cannot activate a machine that an admin has not approved.
                // Pending/rejected machines remain non-bookable until Admin approval.
                if ($lockedMachine->approval_status !== Machine::APPROVAL_APPROVED) {
                    throw ValidationException::withMessages([
                        'operational_status' => 'This machine must be approved by an administrator before it can be activated.',
                    ])->errorBag('operationalStatus');
                }
            }

            // Update only the operational-status field; approval fields are untouched.
            $lockedMachine->forceFill([
                'operational_status' => $newStatus,
            ])->save();
        });

        return redirect()
            ->route('owner.machines.show', $machine)
            ->with('machine_status', 'Machine operational status updated successfully.');
    }

    private function authorizeMachine(Request $request, Machine $machine): void
    {
        $user = $request->user();

        abort_unless(
            $user instanceof User && $user->can('manageRelatedRecords', $machine),
            404,
            'Machine not found.'
        );
    }
}
