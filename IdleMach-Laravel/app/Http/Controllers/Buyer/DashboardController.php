<?php

namespace App\Http\Controllers\Buyer;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $base = Booking::query()->where('buyer_id', $user->getKey());

        $statusCounts = (clone $base)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $awaitingConfirmationCount = (clone $base)
            ->where('status', Booking::STATUS_IN_PROGRESS)
            ->whereNotNull('work_completed_at')
            ->whereNull('completion_confirmed_at')
            ->count();

        $activeInProgressCount = max(0, (int) ($statusCounts[Booking::STATUS_IN_PROGRESS] ?? 0) - $awaitingConfirmationCount);

        $recentBookings = (clone $base)
            ->with([
                'machine:id,name,machine_type,company_id',
                'machine.company:id,company_name',
            ])
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get();

        return view('buyer.dashboard', [
            'totalBookings' => (int) $statusCounts->sum(),
            'expiredCount' => (int) ($statusCounts[Booking::STATUS_EXPIRED] ?? 0),
            'pendingCount' => (int) ($statusCounts[Booking::STATUS_PENDING] ?? 0),
            'confirmedCount' => (int) (($statusCounts[Booking::STATUS_CONFIRMED] ?? 0) + ($statusCounts[Booking::STATUS_ACCEPTED] ?? 0)),
            'inProgressCount' => $activeInProgressCount,
            'awaitingConfirmationCount' => $awaitingConfirmationCount,
            'completedCount' => (int) ($statusCounts[Booking::STATUS_COMPLETED] ?? 0),
            'rejectedCount' => (int) ($statusCounts[Booking::STATUS_REJECTED] ?? 0),
            'cancelledCount' => (int) ($statusCounts[Booking::STATUS_CANCELLED] ?? 0),
            'recentBookings' => $recentBookings,
        ]);
    }
}
