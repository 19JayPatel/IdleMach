<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function index(Request $request): View
    {
        $owner = $request->user();
        $query = $owner->reviewsReceived()
            ->whereHas('booking', fn ($booking) => $booking->where('status', Booking::STATUS_COMPLETED)
                ->whereColumn('bookings.buyer_id', 'reviews.reviewer_id')
                ->whereHas('machine.company', fn ($company) => $company->where('user_id', $owner->id)))
            ->whereBetween('rating', [1, 5]);
        $average = (clone $query)->avg('rating');
        $reviews = $query->with(['reviewer:id,name', 'booking.machine'])->latest('id')->paginate(15);

        return view('owner.reviews', compact('reviews', 'average'));
    }
}
