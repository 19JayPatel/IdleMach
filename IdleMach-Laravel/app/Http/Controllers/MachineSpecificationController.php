<?php

namespace App\Http\Controllers;

use App\Http\Requests\Machine\StoreMachineSpecificationRequest;
use App\Http\Requests\Machine\UpdateMachineSpecificationRequest;
use App\Models\Machine;
use App\Models\MachineSpecification;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MachineSpecificationController extends Controller
{
    /**
     * @var list<string>
     */
    private const EDITABLE_FIELDS = [
        'specification_name',
        'specification_value',
        'unit',
    ];

    public function store(StoreMachineSpecificationRequest $request, Machine $machine): RedirectResponse
    {
        $this->authorizeMachine($request, $machine);

        $validated = $request->validated();

        DB::transaction(function () use ($request, $machine, $validated): void {
            $lockedMachine = Machine::whereKey($machine->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorizeMachine($request, $lockedMachine);

            $this->ensureCapacityAvailable($lockedMachine);
            $this->ensureUniqueName($lockedMachine, $validated['specification_name']);

            $specification = $lockedMachine->specifications()->make();
            $specification->forceFill([
                'sort_order' => $this->nextSortOrder($lockedMachine),
            ]);

            foreach (self::EDITABLE_FIELDS as $field) {
                $specification->{$field} = $validated[$field] ?? null;
            }

            $specification->save();
        });

        return redirect()
            ->route('owner.machines.show', $machine)
            ->with('machine_spec_status', 'Specification added successfully.');
    }

    public function update(UpdateMachineSpecificationRequest $request, Machine $machine, MachineSpecification $specification): RedirectResponse
    {
        $this->authorizeMachine($request, $machine);
        $this->ensureSpecificationBelongsToMachine($machine, $specification);

        $validated = $request->validated();

        DB::transaction(function () use ($request, $machine, $specification, $validated): void {
            $lockedMachine = Machine::whereKey($machine->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorizeMachine($request, $lockedMachine);

            $lockedSpecification = $lockedMachine->specifications()
                ->whereKey($specification->getKey())
                ->lockForUpdate()
                ->first();

            abort_unless($lockedSpecification instanceof MachineSpecification, 404, 'Specification not found.');

            $this->ensureUniqueName($lockedMachine, $validated['specification_name'], $lockedSpecification);

            foreach (self::EDITABLE_FIELDS as $field) {
                if (array_key_exists($field, $validated)) {
                    $lockedSpecification->{$field} = $validated[$field];
                }
            }

            $lockedSpecification->save();
        });

        return redirect()
            ->route('owner.machines.show', $machine)
            ->with('machine_spec_status', 'Specification updated successfully.');
    }

    public function destroy(Request $request, Machine $machine, MachineSpecification $specification): RedirectResponse
    {
        $this->authorizeMachine($request, $machine);
        $this->ensureSpecificationBelongsToMachine($machine, $specification);

        DB::transaction(function () use ($request, $machine, $specification): void {
            $lockedMachine = Machine::whereKey($machine->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorizeMachine($request, $lockedMachine);

            $lockedSpecification = $lockedMachine->specifications()
                ->whereKey($specification->getKey())
                ->lockForUpdate()
                ->first();

            abort_unless($lockedSpecification instanceof MachineSpecification, 404, 'Specification not found.');

            $lockedSpecification->delete();
        });

        return redirect()
            ->route('owner.machines.show', $machine)
            ->with('machine_spec_status', 'Specification deleted successfully.');
    }

    private function authorizeMachine(Request $request, Machine $machine): void
    {
        /** @var User|null $user */
        $user = $request->user();

        abort_unless(
            $user instanceof User && $user->can('manageRelatedRecords', $machine),
            404,
            'Machine not found.'
        );
    }

    private function ensureSpecificationBelongsToMachine(Machine $machine, MachineSpecification $specification): void
    {
        abort_unless(
            (int) $specification->machine_id === (int) $machine->getKey(),
            404,
            'Specification not found.'
        );
    }

    private function ensureCapacityAvailable(Machine $machine): void
    {
        $count = $machine->specifications()->count();

        if ($count >= MachineSpecification::MAX_PER_MACHINE) {
            throw ValidationException::withMessages([
                'specification_name' => 'This machine already has the maximum of '.MachineSpecification::MAX_PER_MACHINE.' specifications.',
            ])->errorBag('specificationCreate');
        }
    }

    private function ensureUniqueName(Machine $machine, string $name, ?MachineSpecification $ignore = null): void
    {
        $query = $machine->specifications()
            ->whereRaw('LOWER(specification_name) = ?', [mb_strtolower($name)]);

        if ($ignore instanceof MachineSpecification) {
            $query->whereKeyNot($ignore->getKey());
        }

        if ($query->exists()) {
            $bag = $ignore instanceof MachineSpecification ? 'specificationUpdate' : 'specificationCreate';

            throw ValidationException::withMessages([
                'specification_name' => 'This specification name has already been added for this machine.',
            ])->errorBag($bag);
        }
    }

    private function nextSortOrder(Machine $machine): int
    {
        $max = $machine->specifications()->max('sort_order');

        return is_numeric($max) ? ((int) $max + 1) : 1;
    }
}
