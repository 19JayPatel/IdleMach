<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class BookingRequestController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $company = $user->company;

        $bookings = Booking::query()
            ->when($company, fn ($q) => $q->whereHas('machine', fn ($mq) => $mq->where('company_id', $company->id)), fn ($q) => $q->whereRaw('1=0'))
            ->with([
                'machine:id,name,machine_code,company_id',
                'buyer:id,name,email',
            ])
            ->latest('created_at')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('owner.booking-requests', [
            'bookings' => $bookings,
        ]);
    }
}