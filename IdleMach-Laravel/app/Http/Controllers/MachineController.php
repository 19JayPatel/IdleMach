<?php

namespace App\Http\Controllers;

use App\Http\Requests\Machine\StoreMachineRequest;
use App\Http\Requests\Machine\UpdateMachineRequest;
use App\Models\Company;
use App\Models\Machine;
use App\Models\MachineImage;
use App\Models\User;
use App\Notifications\MachineApprovalActivity;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class MachineController extends Controller
{
    /**
     * Only these real columns may be written from owner requests.
     *
     * @var list<string>
     */
    private const EDITABLE_FIELDS = [
        'name',
        'machine_type',
        'brand',
        'model',
        'description',
        'address',
        'city',
        'state',
        'pincode',
        'hourly_rate',
    ];

    /**
     * Show only the authenticated owner's company machines.
     */
    public function index(Request $request): View
    {
        $company = $request->user()->company;
        $machines = $company
            ? $company->machines()
                ->with(['images' => fn ($query) => $query->ordered()])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(6)
                ->withQueryString()
            : Machine::query()->whereRaw('1 = 0')->paginate(6);

        return view('owner.machines', compact('machines'));
    }

    /**
     * Show the create form.
     */
    public function create(): View
    {
        return view('owner.add-machine');
    }

    /**
     * Create a pending machine owned by the authenticated owner's company.
     */
    public function store(StoreMachineRequest $request): RedirectResponse
    {
        Gate::authorize('create', Machine::class);

        $company = $this->ownedCompany($request);
        $validated = $request->validated();

        /** @var list<UploadedFile> $imageFiles */
        $imageFiles = $request->file('images', []);
        $createdPaths = [];
        $machine = null;

        try {
            DB::transaction(function () use ($company, $validated, $imageFiles, &$createdPaths, &$machine): void {
                $machine = new Machine;
                $machine->company_id = $company->id;
                $machine->machine_code = $this->generateMachineCode();

                foreach (self::EDITABLE_FIELDS as $field) {
                    $machine->{$field} = $validated[$field] ?? null;
                }

                $machine->approval_status = Machine::APPROVAL_PENDING;
                $machine->operational_status = Machine::OPERATION_INACTIVE;
                $machine->save();

                $hasPrimary = false;
                $sortOrder = 1;

                foreach ($imageFiles as $file) {
                    $path = MachineImage::storeUploadedFile($machine, $file);

                    if ($path === null) {
                        throw ValidationException::withMessages([
                            'images' => 'One of the selected files could not be stored as an image.',
                        ]);
                    }

                    $createdPaths[] = $path;

                    MachineImage::createFor($machine, $path, $sortOrder++, ! $hasPrimary);
                    $hasPrimary = true;
                }

                User::query()->where('role', User::ROLE_ADMIN)->where('status', User::STATUS_ACTIVE)
                    ->eachById(fn (User $admin) => $admin->notify(new MachineApprovalActivity($machine, 'A machine listing is awaiting approval.')));
            });
        } catch (Throwable $exception) {
            if ($machine instanceof Machine) {
                foreach ($createdPaths as $path) {
                    if (! MachineImage::deleteStoredPath($path, (int) $machine->getKey())) {
                        Log::warning('Machine image file cleanup failed after rollback.', [
                            'machine_id' => $machine->getKey(),
                            'image_path' => $path,
                        ]);
                    }
                }
            }

            throw $exception;
        }

        return redirect()->route('owner.machines')
            ->with('machine_status', 'Machine submitted for approval.');
    }

    /**
     * Show real details for one of the owner's machines.
     */
    public function show(Request $request, Machine $machine): View
    {
        $this->authorizeMachine($request, $machine, 'view');

        $machine->load([
            'images' => fn ($query) => $query->ordered(),
            'specifications' => fn ($query) => $query->ordered(),
        ]);

        return view('owner.machine-details', compact('machine'));
    }

    /**
     * Show the edit form for one of the owner's machines.
     */
    public function edit(Request $request, Machine $machine): View
    {
        $this->authorizeMachine($request, $machine, 'update');

        $company = $this->ownedCompany($request);
        $machines = $company->machines()
            ->with(['images' => fn ($query) => $query->ordered()])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(6)
            ->withQueryString();

        return view('owner.machines', [
            'machines' => $machines,
            'editingMachine' => $machine,
        ]);
    }

    public function resubmit(Request $request, Machine $machine): RedirectResponse
    {
        DB::transaction(function () use ($request, $machine) {
            $locked = Machine::lockForUpdate()->findOrFail($machine->id);
            $this->authorizeMachine($request, $locked, 'update');
            if ($locked->approval_status !== Machine::APPROVAL_REJECTED) {
                throw ValidationException::withMessages(['approval_status' => 'Only rejected machines can be resubmitted.']);
            }

            validator($locked->only(self::EDITABLE_FIELDS), (new UpdateMachineRequest)->rules())->validate();
            $history = $locked->rejection_history ?? [];
            $history[] = $locked->only(['rejected_at', 'rejected_by', 'rejection_reason']) + ['resubmitted_at' => now()];
            $locked->forceFill([
                'rejection_history' => $history,
                'approval_status' => Machine::APPROVAL_PENDING,
                'rejected_at' => null,
                'rejected_by' => null,
                'rejection_reason' => null,
            ])->save();
            User::where('role', User::ROLE_ADMIN)->where('status', User::STATUS_ACTIVE)
                ->eachById(fn (User $admin) => $admin->notify(new MachineApprovalActivity($locked, 'Resubmitted for approval.')));
        }, 3);

        return redirect()->route('owner.machines.show', $machine)->with('machine_status', 'Resubmitted for approval.');
    }

    /**
     * Update only the editable details of the owner's machine.
     */
    public function update(UpdateMachineRequest $request, Machine $machine): RedirectResponse
    {
        $this->authorizeMachine($request, $machine, 'update');

        $validated = $request->validated();

        foreach (self::EDITABLE_FIELDS as $field) {
            if (array_key_exists($field, $validated)) {
                $machine->{$field} = $validated[$field];
            }
        }

        $machine->save();

        return redirect()->route('owner.machines.show', $machine)
            ->with('machine_status', 'Machine details updated successfully.');
    }

    /**
     * Delete an eligible machine, never one with protected booking records.
     */
    public function destroy(Request $request, Machine $machine): RedirectResponse
    {
        $this->authorizeMachine($request, $machine, 'delete');

        $imagePaths = [];

        DB::transaction(function () use ($request, $machine, &$imagePaths): void {
            $lockedMachine = Machine::whereKey($machine->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            // Recheck ownership against the locked row before deleting.
            $this->authorizeMachine($request, $lockedMachine, 'delete');

            if ($lockedMachine->bookings()->exists()) {
                throw ValidationException::withMessages([
                    'machine_delete' => 'This machine cannot be deleted because it has booking records.',
                ]);
            }

            // Collect the stored paths before the machine-image rows are removed
            // by the existing database foreign-key cascade rules.
            $imagePaths = $lockedMachine->images()
                ->pluck('image_path')
                ->filter(fn ($path): bool => is_string($path))
                ->values()
                ->all();

            // Related machine rows (images, specifications, weekly schedules,
            // availability exceptions, reserved periods) are removed by existing
            // database foreign-key cascade rules. Bookings remain protected by a
            // restrictive foreign key and the explicit check above.
            $lockedMachine->delete();
        });

        // File cleanup happens only after the database transaction committed.
        foreach ($imagePaths as $path) {
            if (! MachineImage::deleteStoredPath($path, (int) $machine->getKey())) {
                Log::warning('Machine image file cleanup failed after machine delete.', [
                    'machine_id' => $machine->getKey(),
                    'image_path' => $path,
                ]);
            }
        }

        return redirect()->route('owner.machines')
            ->with('machine_status', 'Machine deleted successfully.');
    }

    /**
     * Resolve the company through the authenticated user only.
     */
    private function ownedCompany(Request $request): Company
    {
        /** @var User $user */
        $user = $request->user();
        $company = $user->company;

        abort_unless($company instanceof Company, 404, 'Company not found.');

        return $company;
    }

    /**
     * Reuse MachinePolicy while hiding another company's records with 404.
     */
    private function authorizeMachine(Request $request, Machine $machine, string $ability): void
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->can($ability, $machine), 404, 'Machine not found.');
    }

    /**
     * Generate a unique server-controlled machine code.
     */
    private function generateMachineCode(): string
    {
        do {
            $code = 'MCH-'.strtoupper(Str::random(10));
        } while (Machine::where('machine_code', $code)->exists());

        return $code;
    }
}
