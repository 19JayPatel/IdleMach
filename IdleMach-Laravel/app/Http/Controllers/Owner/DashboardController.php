<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Machine;
use App\Models\Payment;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $owner = $request->user();
        $company = $owner->company;
        $companyId = $company?->id;

        $machineQuery = Machine::query()->when(
            $companyId,
            fn ($query) => $query->where('company_id', $companyId),
            fn ($query) => $query->whereRaw('1 = 0')
        );

        $totalMachines = (clone $machineQuery)->count();
        $pendingMachines = (clone $machineQuery)->where('approval_status', Machine::APPROVAL_PENDING)->count();
        $activeBookableMachines = (clone $machineQuery)
            ->where('approval_status', Machine::APPROVAL_APPROVED)
            ->where('operational_status', Machine::OPERATION_ACTIVE)
            ->count();

        $bookingBase = Booking::query()->when(
            $companyId,
            fn ($query) => $query->whereHas('machine', fn ($machine) => $machine->where('company_id', $companyId)),
            fn ($query) => $query->whereRaw('1 = 0')
        );

        $pendingBookingRequests = (clone $bookingBase)->where('status', 'pending')->count();
        $acceptedBookings = (clone $bookingBase)->where('status', 'accepted')->count();
        $ongoingWork = (clone $bookingBase)->where('status', 'in_progress')->count();
        $completedWork = (clone $bookingBase)->where('status', 'completed')->count();

        $successfulPaymentsQuery = Payment::query()
            ->where('status', 'successful')
            ->when(
                $companyId,
                fn ($query) => $query->whereHas('booking.machine', fn ($machine) => $machine->where('company_id', $companyId)),
                fn ($query) => $query->whereRaw('1 = 0')
            );

        $hasSuccessfulPayments = (clone $successfulPaymentsQuery)->exists();
        $totalEarnings = (string) ((clone $successfulPaymentsQuery)->sum('amount') ?? '0.00');

        $reviewQuery = $owner->reviewsReceived()
            ->whereBetween('rating', [1, 5])
            ->whereHas('booking', function ($booking) use ($companyId, $owner) {
                $booking->where('status', 'completed')
                    ->where('buyer_id', '!=', $owner->id)
                    ->when(
                        $companyId,
                        fn ($query) => $query->whereHas('machine', fn ($machine) => $machine->where('company_id', $companyId)),
                        fn ($query) => $query->whereRaw('1 = 0')
                    );
            })
            ->whereHas('booking.machine.company', fn ($company) => $company->where('user_id', $owner->id));

        $reviewCount = (clone $reviewQuery)->count();
        $averageRating = $reviewCount > 0 ? round((float) (clone $reviewQuery)->avg('rating'), 1) : null;

        // The documented capacity rule is not implemented, so no capacity figure
        // is inferred from raw weekly schedules. Show an honest unavailable state.
        $scheduleAvailable = false;
        $weeklyScheduleMinutes = 0;

        $activities = $this->activities($companyId);

        return view('owner.dashboard', [
            'company' => $company,
            'totalMachines' => $totalMachines,
            'pendingMachines' => $pendingMachines,
            'activeBookableMachines' => $activeBookableMachines,
            'pendingBookingRequests' => $pendingBookingRequests,
            'acceptedBookings' => $acceptedBookings,
            'ongoingWork' => $ongoingWork,
            'completedWork' => $completedWork,
            'hasSuccessfulPayments' => $hasSuccessfulPayments,
            'totalEarnings' => $totalEarnings,
            'reviewCount' => $reviewCount,
            'averageRating' => $averageRating,
            'weeklyScheduleMinutes' => $weeklyScheduleMinutes,
            'scheduleAvailable' => $scheduleAvailable,
            'recentActivities' => $activities,
        ]);
    }

    private function activities(?int $companyId): Collection
    {
        if (! $companyId) {
            return collect();
        }

        $items = collect();

        $machines = Machine::query()
            ->where('company_id', $companyId)
            ->latest('updated_at')
            ->limit(10)
            ->get(['id', 'name', 'approval_status', 'created_at', 'approved_at', 'rejected_at']);

        foreach ($machines as $machine) {
            $items->push([
                'at' => $machine->created_at,
                'icon' => 'fa-circle-plus',
                'style' => 'activity-icon-info',
                'text' => 'Machine listing created: '.$machine->name.'.',
            ]);

            if ($machine->approval_status === Machine::APPROVAL_APPROVED && $machine->approved_at) {
                $items->push([
                    'at' => $machine->approved_at,
                    'icon' => 'fa-circle-check',
                    'style' => 'activity-icon-success',
                    'text' => 'Machine approved: '.$machine->name.'.',
                ]);
            }

            if ($machine->approval_status === Machine::APPROVAL_REJECTED && $machine->rejected_at) {
                $items->push([
                    'at' => $machine->rejected_at,
                    'icon' => 'fa-circle-xmark',
                    'style' => 'activity-icon-warning',
                    'text' => 'Machine rejected: '.$machine->name.'.',
                ]);
            }
        }

        $bookings = Booking::query()
            ->whereHas('machine', fn ($query) => $query->where('company_id', $companyId))
            ->with(['machine:id,name', 'buyer:id,name'])
            ->latest('updated_at')
            ->limit(10)
            ->get(['id', 'booking_number', 'buyer_id', 'machine_id', 'status', 'created_at', 'accepted_at', 'work_started_at', 'work_completed_at', 'completion_confirmed_at']);

        foreach ($bookings as $booking) {
            $label = $booking->booking_number ?: 'Booking #'.$booking->id;
            $machineName = $booking->machine?->name ?: 'a machine';
            $buyerName = $booking->buyer?->name ?: 'a buyer';

            $items->push([
                'at' => $booking->created_at,
                'icon' => 'fa-inbox',
                'style' => 'activity-icon-info',
                'text' => 'Booking request '.$label.' received from '.$buyerName.' for '.$machineName.'.',
            ]);

            if ($booking->accepted_at) {
                $items->push([
                    'at' => $booking->accepted_at,
                    'icon' => 'fa-calendar-check',
                    'style' => 'activity-icon-success',
                    'text' => 'Booking '.$label.' was accepted.',
                ]);
            }

            if ($booking->work_started_at) {
                $items->push([
                    'at' => $booking->work_started_at,
                    'icon' => 'fa-screwdriver-wrench',
                    'style' => 'activity-icon-warning',
                    'text' => 'Work started for booking '.$label.'.',
                ]);
            }

            $completedAt = $booking->completion_confirmed_at ?? $booking->work_completed_at;
            if ($completedAt) {
                $items->push([
                    'at' => $completedAt,
                    'icon' => 'fa-circle-check',
                    'style' => 'activity-icon-success',
                    'text' => 'Work completed for booking '.$label.'.',
                ]);
            }
        }

        $payments = Payment::query()
            ->where('status', 'successful')
            ->whereHas('booking.machine', fn ($query) => $query->where('company_id', $companyId))
            ->with(['booking:id,booking_number'])
            ->latest('paid_at')
            ->latest('created_at')
            ->limit(10)
            ->get(['id', 'booking_id', 'amount', 'paid_at', 'created_at']);

        foreach ($payments as $payment) {
            $label = $payment->booking?->booking_number ?: 'a booking';
            $items->push([
                'at' => $payment->paid_at ?? $payment->created_at,
                'icon' => 'fa-indian-rupee-sign',
                'style' => 'activity-icon-success',
                'text' => 'Successful payment recorded for '.$label.' (Rs. '.number_format((float) $payment->amount, 2).').',
            ]);
        }

        return $items
            ->filter(fn ($item) => $item['at'] instanceof Carbon || ! empty($item['at']))
            ->sortByDesc(fn ($item) => $item['at'] instanceof Carbon ? $item['at']->timestamp : Carbon::parse($item['at'])->timestamp)
            ->values()
            ->take(5);
    }
}
