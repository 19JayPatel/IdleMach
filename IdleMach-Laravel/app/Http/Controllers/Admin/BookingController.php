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

        $bookings = Booking::query()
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
            })
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $statuses = Booking::query()->select('status')->distinct()->orderBy('status')->pluck('status');

        $summary = [
            'total' => Booking::query()->count(),
            'confirmed' => Booking::query()->where('status', 'confirmed')->count(),
            'completed' => Booking::query()->where('status', 'completed')->count(),
            'pending' => Booking::query()->where('status', 'pending')->count(),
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
