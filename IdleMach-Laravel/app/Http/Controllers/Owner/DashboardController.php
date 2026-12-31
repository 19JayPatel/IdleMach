<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Machine;
use App\Services\BookingAvailabilityService;
use App\Support\BookingTime;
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
            fn ($q) => $q->where('company_id', $companyId),
            fn ($q) => $q->whereRaw('1 = 0')
        );

        $totalMachines = (clone $machineQuery)->count();
        $pendingMachines = (clone $machineQuery)->where('approval_status', Machine::APPROVAL_PENDING)->count();
        $activeBookableMachines = (clone $machineQuery)
            ->where('approval_status', Machine::APPROVAL_APPROVED)
            ->where('operational_status', Machine::OPERATION_ACTIVE)
            ->count();

        $bookingBase = Booking::query()->when(
            $companyId,
            fn ($q) => $q->whereHas('machine', fn ($mq) => $mq->where('company_id', $companyId)),
            fn ($q) => $q->whereRaw('1 = 0')
        );

        $statusCounts = (clone $bookingBase)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $pendingBookingRequests = (int) ($statusCounts[Booking::STATUS_PENDING] ?? 0);
        $confirmedBookings = (int) (($statusCounts[Booking::STATUS_CONFIRMED] ?? 0) + ($statusCounts[Booking::STATUS_ACCEPTED] ?? 0));
        $ongoingWork = (int) ($statusCounts[Booking::STATUS_IN_PROGRESS] ?? 0);
        $awaitingBuyerConfirmation = (clone $bookingBase)
            ->where('status', Booking::STATUS_IN_PROGRESS)
            ->whereNotNull('work_completed_at')
            ->whereNull('completion_confirmed_at')
            ->count();
        $completedWork = (int) ($statusCounts[Booking::STATUS_COMPLETED] ?? 0);

        $reviewsQuery = $owner->reviewsReceived()
            ->whereBetween('rating', [1, 5])
            ->whereHas('booking', function ($q) use ($owner, $companyId) {
                $q->where('status', Booking::STATUS_COMPLETED)
                    ->where('buyer_id', '!=', $owner->id)
                    ->when(
                        $companyId,
                        fn ($mq) => $mq->whereHas('machine', fn ($mm) => $mm->where('company_id', $companyId)),
                        fn ($mq) => $mq->whereRaw('1 = 0')
                    );
            })
            ->whereHas('booking.machine.company', fn ($q) => $q->where('user_id', $owner->id));

        $reviewCount = (clone $reviewsQuery)->count();
        $averageRating = $reviewCount > 0 ? round((float) (clone $reviewsQuery)->avg('rating'), 1) : null;

        $week = BookingTime::today()->startOfWeek(1);
        $range = [$week->toDateString(), $week->addWeek()->toDateString()];
        $availability = app(BookingAvailabilityService::class);
        $rows = (clone $machineQuery)->bookable()->with([
            'weeklySchedules' => fn ($q) => $q->where('is_active', true),
            'availabilityExceptions' => fn ($q) => $q->where('exception_date', '>=', $range[0])->where('exception_date', '<', $range[1]),
            'reservedPeriods' => fn ($q) => $q->where('reserved_date', '>=', $range[0])->where('reserved_date', '<', $range[1]),
            'bookings' => fn ($q) => $q->where('required_date', '>=', $range[0])->where('required_date', '<', $range[1])
                ->select('machine_id', 'required_date', 'start_time', 'end_time', 'status'),
        ])->get(['id', 'name'])->map(fn ($machine) => ['name' => $machine->name] + $availability->weeklyCapacity($machine, $week));
        $scheduleAvailable = $rows->sum('scheduled') > 0;
        $weeklyScheduleMinutes = (int) floor($rows->sum('available') / 60);
        $total = ['name' => 'All bookable machines'];
        foreach (['scheduled', 'unavailable', 'booked', 'available'] as $key) {
            $total[$key] = $rows->sum($key);
        }

        $recentActivities = $this->activities($companyId);

        return view('owner.dashboard', [
            'company' => $company,
            'capacityRows' => $rows->prepend($total),
            'week' => $week,
            'totalMachines' => $totalMachines,
            'pendingMachines' => $pendingMachines,
            'activeBookableMachines' => $activeBookableMachines,
            'expiredCount' => (int) ($statusCounts[Booking::STATUS_EXPIRED] ?? 0),
            'pendingBookingRequests' => $pendingBookingRequests,
            'confirmedBookings' => $confirmedBookings,
            'acceptedBookings' => $confirmedBookings,
            'ongoingWork' => $ongoingWork,
            'awaitingBuyerConfirmation' => $awaitingBuyerConfirmation,
            'completedWork' => $completedWork,
            'reviewCount' => $reviewCount,
            'averageRating' => $averageRating,
            'weeklyScheduleMinutes' => $weeklyScheduleMinutes,
            'scheduleAvailable' => $scheduleAvailable,
            'recentActivities' => $recentActivities,
        ]);
    }

    private function activities(?int $companyId): Collection
    {
        if (! $companyId) {
            return collect();
        }

        $activities = collect();

        $machines = Machine::query()
            ->where('company_id', $companyId)
            ->latest('updated_at')
            ->limit(10)
            ->get(['id', 'name', 'approval_status', 'created_at', 'approved_at', 'rejected_at']);

        foreach ($machines as $machine) {
            $activities->push([
                'at' => $machine->created_at,
                'icon' => 'fa-circle-plus',
                'style' => 'activity-icon-info',
                'text' => 'Machine listing created: '.$machine->name.'.',
            ]);

            if ($machine->approval_status === Machine::APPROVAL_APPROVED && $machine->approved_at) {
                $activities->push([
                    'at' => $machine->approved_at,
                    'icon' => 'fa-circle-check',
                    'style' => 'activity-icon-success',
                    'text' => 'Machine approved: '.$machine->name.'.',
                ]);
            }

            if ($machine->approval_status === Machine::APPROVAL_REJECTED && $machine->rejected_at) {
                $activities->push([
                    'at' => $machine->rejected_at,
                    'icon' => 'fa-circle-xmark',
                    'style' => 'activity-icon-warning',
                    'text' => 'Machine rejected: '.$machine->name.'.',
                ]);
            }
        }

        $bookings = Booking::query()
            ->whereHas('machine', fn ($q) => $q->where('company_id', $companyId))
            ->with(['machine:id,name', 'buyer:id,name'])
            ->latest('updated_at')
            ->limit(10)
            ->get(['id', 'booking_number', 'buyer_id', 'machine_id', 'status', 'created_at', 'accepted_at', 'work_started_at', 'work_completed_at', 'completion_confirmed_at', 'cancelled_at']);

        foreach ($bookings as $booking) {
            $ref = $booking->booking_number ?: 'Booking #'.$booking->id;
            $machineName = $booking->machine?->name ?: 'a machine';
            $buyerName = $booking->buyer?->name ?: 'a buyer';

            $activities->push([
                'at' => $booking->created_at,
                'icon' => 'fa-inbox',
                'style' => 'activity-icon-info',
                'text' => 'Booking request '.$ref.' received from '.$buyerName.' for '.$machineName.'.',
            ]);

            if ($booking->accepted_at) {
                $activities->push([
                    'at' => $booking->accepted_at,
                    'icon' => 'fa-calendar-check',
                    'style' => 'activity-icon-success',
                    'text' => 'Booking '.$ref.' was accepted/confirmed.',
                ]);
            }

            if ($booking->work_started_at) {
                $activities->push([
                    'at' => $booking->work_started_at,
                    'icon' => 'fa-screwdriver-wrench',
                    'style' => 'activity-icon-warning',
                    'text' => 'Work started for booking '.$ref.'.',
                ]);
            }

            if ($booking->work_completed_at && ! $booking->completion_confirmed_at) {
                $activities->push([
                    'at' => $booking->work_completed_at,
                    'icon' => 'fa-clipboard-check',
                    'style' => 'activity-icon-info',
                    'text' => 'Work marked finished for '.$ref.' (awaiting buyer confirmation).',
                ]);
            }

            if ($booking->completion_confirmed_at) {
                $activities->push([
                    'at' => $booking->completion_confirmed_at,
                    'icon' => 'fa-circle-check',
                    'style' => 'activity-icon-success',
                    'text' => 'Booking '.$ref.' was completed.',
                ]);
            }

            if ($booking->cancelled_at && in_array($booking->status, [Booking::STATUS_CANCELLED, Booking::STATUS_REJECTED], true)) {
                $activities->push([
                    'at' => $booking->cancelled_at,
                    'icon' => 'fa-circle-xmark',
                    'style' => 'activity-icon-warning',
                    'text' => 'Booking '.$ref.' was '.str_replace('_', ' ', $booking->status).'.',
                ]);
            }
        }

        return $activities
            ->filter(fn ($item) => $item['at'] instanceof Carbon || ! empty($item['at']))
            ->sortByDesc(fn ($item) => $item['at'] instanceof Carbon ? $item['at']->timestamp : Carbon::parse($item['at'])->timestamp)
            ->values()
            ->take(5);
    }
}
