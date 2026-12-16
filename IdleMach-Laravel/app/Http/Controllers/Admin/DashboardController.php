<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;

use App\Models\Booking;
use App\Models\Machine;
use App\Models\Payment;
use App\Models\Review;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $totalUsers = User::query()->count();
        $totalOwners = User::query()->where('role', User::ROLE_OWNER)->count();
        $totalBuyers = User::query()->where('role', User::ROLE_BUYER)->count();

        $machineCounts = Machine::query()
            ->selectRaw('count(*) as total')
            ->selectRaw("sum(case when approval_status = ? then 1 else 0 end) as pending_approvals", [Machine::APPROVAL_PENDING])
            ->selectRaw("sum(case when approval_status = ? then 1 else 0 end) as approved_machines", [Machine::APPROVAL_APPROVED])
            ->selectRaw("sum(case when approval_status = ? then 1 else 0 end) as rejected_machines", [Machine::APPROVAL_REJECTED])
            ->selectRaw("sum(case when operational_status = ? then 1 else 0 end) as active_machines", [Machine::OPERATION_ACTIVE])
            ->selectRaw("sum(case when operational_status = ? then 1 else 0 end) as inactive_machines", [Machine::OPERATION_INACTIVE])
            ->selectRaw("sum(case when operational_status = 'maintenance' then 1 else 0 end) as maintenance_machines")
            ->first();

        $totalBookings = Booking::query()->count();
        $bookingStatuses = Booking::query()
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->orderBy('status')
            ->pluck('total', 'status');

        $successfulPaymentTotal = (string) (Payment::query()
            ->where('status', 'successful')
            ->sum('amount') ?? '0.00');
        $successfulPaymentCount = Payment::query()->where('status', 'successful')->count();
        $totalReviews = Review::query()->count();

        $recentMachines = Machine::query()
            ->with(['company:id,company_name'])
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get(['id', 'machine_code', 'name', 'approval_status', 'created_at', 'company_id']);

        $recentBookings = Booking::query()
            ->with(['machine:id,name,machine_code', 'buyer:id,name'])
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get(['id', 'booking_number', 'status', 'total_amount', 'created_at', 'machine_id', 'buyer_id']);

        $recentPayments = Payment::query()
            ->with(['booking:id,booking_number'])
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get(['id', 'payment_reference', 'booking_id', 'amount', 'status', 'created_at', 'paid_at']);

        return view('admin.dashboard', [
            'totalUsers' => $totalUsers,
            'totalOwners' => $totalOwners,
            'totalBuyers' => $totalBuyers,
            'totalMachines' => (int) ($machineCounts->total ?? 0),
            'pendingApprovals' => (int) ($machineCounts->pending_approvals ?? 0),
            'approvedMachines' => (int) ($machineCounts->approved_machines ?? 0),
            'rejectedMachines' => (int) ($machineCounts->rejected_machines ?? 0),
            'activeMachines' => (int) ($machineCounts->active_machines ?? 0),
            'inactiveMachines' => (int) ($machineCounts->inactive_machines ?? 0),
            'maintenanceMachines' => (int) ($machineCounts->maintenance_machines ?? 0),
            'totalBookings' => $totalBookings,
            'bookingStatuses' => $bookingStatuses,
            'successfulPaymentTotal' => $successfulPaymentTotal,
            'successfulPaymentCount' => $successfulPaymentCount,
            'totalReviews' => $totalReviews,
            'recentMachines' => $recentMachines,
            'recentBookings' => $recentBookings,
            'recentPayments' => $recentPayments,
        ]);
    }
}
