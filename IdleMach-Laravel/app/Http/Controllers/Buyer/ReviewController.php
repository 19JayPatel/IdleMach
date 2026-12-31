<?php

namespace App\Http\Controllers\Buyer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Buyer\StoreReviewRequest;
use App\Models\Booking;
use App\Models\Review;
use App\Notifications\BookingActivity;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ReviewController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $eligible = $user->bookings()->where('status', Booking::STATUS_COMPLETED)->whereDoesntHave('review')
            ->with('machine.company')->latest('id')->paginate(10, ['*'], 'eligible_page')->withQueryString();
        $reviews = $user->reviewsGiven()->with('booking.machine.company')->latest('id')
            ->paginate(10, ['*'], 'reviews_page')->withQueryString();

        return view('buyer.reviews', compact('eligible', 'reviews'));
    }

    public function store(StoreReviewRequest $request, Booking $booking): RedirectResponse
    {
        try {
            DB::transaction(function () use ($request, $booking): void {
                $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
                Gate::authorize('review', $locked);

                if ($locked->status !== Booking::STATUS_COMPLETED) {
                    throw ValidationException::withMessages(['rating' => 'You can review only a completed booking.']);
                }

                if ($locked->review()->exists()) {
                    throw ValidationException::withMessages(['rating' => 'You have already reviewed this booking.']);
                }

                $owner = $locked->machine->company->user;
                $review = new Review($request->validated());
                $review->booking_id = $locked->id;
                $review->reviewer_id = $request->user()->id;
                $review->reviewee_id = $owner->id;
                $review->save();
                $owner?->notify(new BookingActivity($locked, 'The buyer submitted a review.'));
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            if ($booking->review()->exists()) {
                throw ValidationException::withMessages(['rating' => 'You have already reviewed this booking.']);
            }
            throw $e;
        }

        return redirect()->route('buyer.booking-requests.show', $booking)->with('booking_status', 'Review submitted successfully.');
    }
}
