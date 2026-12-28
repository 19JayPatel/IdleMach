<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');

        $bookingsQuery = Booking::query()
            ->with([
                'machine:id,name,machine_code,company_id',
                'machine.company:id,company_name,user_id',
                'machine.company.user:id,name',
                'buyer:id,name,email',
            ])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('booking_number', 'like', '%'.$search.'%')
                        ->orWhere('status', 'like', '%'.$search.'%')
                        ->orWhereHas('buyer', fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%'))
                        ->orWhereHas('machine', fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('machine_code', 'like', '%'.$search.'%'))
                        ->orWhereHas('machine.company', fn ($q) => $q->where('company_name', 'like', '%'.$search.'%'));
                });
            });

        if ($status === 'awaiting_buyer_confirmation') {
            $bookingsQuery->where('status', Booking::STATUS_IN_PROGRESS)
                ->whereNotNull('work_completed_at')
                ->whereNull('completion_confirmed_at');
        } elseif ($status === Booking::STATUS_IN_PROGRESS) {
            $bookingsQuery->where('status', Booking::STATUS_IN_PROGRESS)
                ->where(function ($q) {
                    $q->whereNull('work_completed_at')->orWhereNotNull('completion_confirmed_at');
                });
        } elseif ($status !== '') {
            $bookingsQuery->where('status', $status);
        }

        $bookings = $bookingsQuery
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $statuses = Booking::query()->select('status')->distinct()->orderBy('status')->pluck('status')->all();
        if (! in_array(Booking::STATUS_IN_PROGRESS, $statuses, true)) {
            // keep default list; awaiting is a derived filter option
        }

        $summary = [
            'total' => Booking::query()->count(),
            'pending' => Booking::query()->where('status', Booking::STATUS_PENDING)->count(),
            'confirmed' => Booking::query()->whereIn('status', [Booking::STATUS_CONFIRMED, Booking::STATUS_ACCEPTED])->count(),
            'in_progress' => Booking::query()->where('status', Booking::STATUS_IN_PROGRESS)->where(function ($q) {
                $q->whereNull('work_completed_at')->orWhereNotNull('completion_confirmed_at');
            })->count(),
            'awaiting_confirmation' => Booking::query()->where('status', Booking::STATUS_IN_PROGRESS)
                ->whereNotNull('work_completed_at')
                ->whereNull('completion_confirmed_at')
                ->count(),
            'completed' => Booking::query()->where('status', Booking::STATUS_COMPLETED)->count(),
        ];

        return view('admin.bookings', [
            'bookings' => $bookings,
            'statuses' => $statuses,
            'search' => $search,
            'status' => $status,
            'summary' => $summary,
        ]);
    }
}
