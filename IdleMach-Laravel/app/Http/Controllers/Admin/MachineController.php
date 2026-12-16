<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;

use App\Models\Machine;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class MachineController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $approval = (string) $request->query('approval_status', '');
        $operational = (string) $request->query('operational_status', '');

        $machines = Machine::query()
            ->with([
                'company:id,user_id,company_name,city,state',
                'company.user:id,name,email',
                'images' => fn ($q) => $q->ordered(),
            ])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', '%'.$search.'%')
                        ->orWhere('machine_code', 'like', '%'.$search.'%')
                        ->orWhere('machine_type', 'like', '%'.$search.'%')
                        ->orWhere('city', 'like', '%'.$search.'%')
                        ->orWhereHas('company', fn ($c) => $c->where('company_name', 'like', '%'.$search.'%'))
                        ->orWhereHas('company.user', fn ($u) => $u->where('name', 'like', '%'.$search.'%'));
                });
            })
            ->when(in_array($approval, [Machine::APPROVAL_PENDING, Machine::APPROVAL_APPROVED, Machine::APPROVAL_REJECTED], true), fn ($q) => $q->where('approval_status', $approval))
            ->when(in_array($operational, [Machine::OPERATION_ACTIVE, Machine::OPERATION_INACTIVE, 'maintenance'], true), fn ($q) => $q->where('operational_status', $operational))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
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

        $summary = [
            'total' => Machine::query()->count(),
            'pending' => Machine::query()->where('approval_status', Machine::APPROVAL_PENDING)->count(),
            'approved' => Machine::query()->where('approval_status', Machine::APPROVAL_APPROVED)->count(),
            'rejected' => Machine::query()->where('approval_status', Machine::APPROVAL_REJECTED)->count(),
        ];

        return view('admin.machines', [
            'machines' => $machines,
            'selectedMachine' => $selectedMachine,
            'search' => $search,
            'approval' => $approval,
            'operational' => $operational,
            'summary' => $summary,
        ]);
    }
}
