<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ApproveMachineRequest;
use App\Http\Requests\Admin\RejectMachineRequest;
use App\Models\Machine;
use App\Notifications\MachineApprovalActivity;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MachineApprovalController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));

        $machines = Machine::query()
            ->with([
                'company:id,user_id,company_name,city,state',
                'company.user:id,name,email',
                'images' => fn ($q) => $q->ordered(),
                'specifications' => fn ($q) => $q->ordered(),
            ])
            ->where('approval_status', Machine::APPROVAL_PENDING)
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', '%'.$search.'%')
                        ->orWhere('machine_code', 'like', '%'.$search.'%')
                        ->orWhere('machine_type', 'like', '%'.$search.'%')
                        ->orWhereHas('company', fn ($c) => $c->where('company_name', 'like', '%'.$search.'%'))
                        ->orWhereHas('company.user', fn ($u) => $u->where('name', 'like', '%'.$search.'%'));
                });
            })
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        $selectedMachine = null;
        $selectedId = $request->integer('machine');
        if ($selectedId > 0) {
            $selectedMachine = Machine::query()
                ->with([
                    'company.user:id,name,email,role,status',
                    'images' => fn ($q) => $q->ordered(),
                    'specifications' => fn ($q) => $q->ordered(),
                    'weeklySchedules' => fn ($q) => $q->orderBy('day_of_week'),
                    'availabilityExceptions' => fn ($q) => $q->orderByDesc('exception_date'),
                    'reservedPeriods' => fn ($q) => $q->orderByDesc('reserved_date')->orderByDesc('start_time'),
                    'approvedBy:id,name',
                    'rejectedBy:id,name',
                ])
                ->find($selectedId);
        }

        return view('admin.machine-approvals', [
            'machines' => $machines,
            'selectedMachine' => $selectedMachine,
            'search' => $search,
            'pendingCount' => Machine::query()->where('approval_status', Machine::APPROVAL_PENDING)->count(),
        ]);
    }

    public function approve(ApproveMachineRequest $request, Machine $machine): RedirectResponse
    {
        $admin = $request->user();

        DB::transaction(function () use ($admin, $machine): void {
            $locked = Machine::query()->whereKey($machine->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->approval_status !== Machine::APPROVAL_PENDING) {
                throw ValidationException::withMessages([
                    'approval_status' => $this->statusMessage($locked),
                ])->errorBag('machineApproval');
            }

            $locked->forceFill([
                'approval_status' => Machine::APPROVAL_APPROVED,
                'approved_by' => $admin?->getKey(),
                'approved_at' => now(),
                'rejected_by' => null,
                'rejected_at' => null,
                'rejection_reason' => null,
                // Operational status intentionally unchanged.
            ])->save();
            $locked->company->user?->notify(new MachineApprovalActivity($locked, 'Your machine listing was approved.'));
        });

        return redirect()
            ->route('admin.machine-approvals', array_filter([
                'machine' => $machine->getKey(),
                'search' => $request->input('return_search'),
            ], fn ($v) => $v !== null && $v !== ''))
            ->with('admin_machine_status', 'Machine approved successfully. The owner can now activate it when ready.');
    }

    public function reject(RejectMachineRequest $request, Machine $machine): RedirectResponse
    {
        $admin = $request->user();
        $reason = trim((string) $request->validated('rejection_reason'));

        DB::transaction(function () use ($admin, $machine, $reason): void {
            $locked = Machine::query()->whereKey($machine->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->approval_status !== Machine::APPROVAL_PENDING) {
                throw ValidationException::withMessages([
                    'approval_status' => $this->statusMessage($locked),
                ])->errorBag('machineApproval');
            }

            $locked->forceFill([
                'approval_status' => Machine::APPROVAL_REJECTED,
                'rejected_by' => $admin?->getKey(),
                'rejected_at' => now(),
                'rejection_reason' => $reason !== '' ? $reason : null,
                'approved_by' => null,
                'approved_at' => null,
                // Operational status intentionally unchanged.
            ])->save();
            $locked->company->user?->notify(new MachineApprovalActivity($locked, 'Your machine listing was rejected. View the reason in machine details.'));
        });

        return redirect()
            ->route('admin.machine-approvals', array_filter([
                'machine' => $machine->getKey(),
                'search' => $request->input('return_search'),
            ], fn ($v) => $v !== null && $v !== ''))
            ->with('admin_machine_status', 'Machine rejected. The owner can review the reason and update the listing.');
    }

    private function statusMessage(Machine $machine): string
    {
        return match ($machine->approval_status) {
            Machine::APPROVAL_APPROVED => 'This machine has already been approved.',
            Machine::APPROVAL_REJECTED => 'This machine has already been rejected.',
            default => 'This machine cannot be moderated in its current state.',
        };
    }
}
