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

class ReportController extends Controller
{
    public function __invoke(): View
    {
        $userCounts = [
            'total' => User::query()->count(),
            'owners' => User::query()->where('role', User::ROLE_OWNER)->count(),
            'buyers' => User::query()->where('role', User::ROLE_BUYER)->count(),
            'admins' => User::query()->where('role', User::ROLE_ADMIN)->count(),
            'active' => User::query()->where('status', User::STATUS_ACTIVE)->count(),
            'blocked' => User::query()->where('status', User::STATUS_BLOCKED)->count(),
        ];

        $machineCounts = [
            'total' => Machine::query()->count(),
            'pending' => Machine::query()->where('approval_status', Machine::APPROVAL_PENDING)->count(),
            'approved' => Machine::query()->where('approval_status', Machine::APPROVAL_APPROVED)->count(),
            'rejected' => Machine::query()->where('approval_status', Machine::APPROVAL_REJECTED)->count(),
            'active' => Machine::query()->where('operational_status', Machine::OPERATION_ACTIVE)->count(),
            'inactive' => Machine::query()->where('operational_status', Machine::OPERATION_INACTIVE)->count(),
            'maintenance' => Machine::query()->where('operational_status', 'maintenance')->count(),
        ];

        $bookingStatuses = Booking::query()
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->orderBy('status')
            ->pluck('total', 'status');

        $paymentSummary = [
            'total' => Payment::query()->count(),
            'successful_count' => Payment::query()->where('status', 'successful')->count(),
            'successful_amount' => (string) (Payment::query()->where('status', 'successful')->sum('amount') ?? '0.00'),
            'pending_count' => Payment::query()->where('status', 'pending')->count(),
            'failed_count' => Payment::query()->where('status', 'failed')->count(),
        ];

        $reviewSummary = [
            'total' => Review::query()->count(),
            'average' => round((float) (Review::query()->avg('rating') ?? 0), 2),
        ];

        $maxBookingCount = max(1, (int) $bookingStatuses->max());

        return view('admin.reports', [
            'userCounts' => $userCounts,
            'machineCounts' => $machineCounts,
            'bookingStatuses' => $bookingStatuses,
            'paymentSummary' => $paymentSummary,
            'reviewSummary' => $reviewSummary,
            'maxBookingCount' => $maxBookingCount,
        ]);
    }
}
