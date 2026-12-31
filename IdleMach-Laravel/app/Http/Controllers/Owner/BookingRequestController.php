<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Http\Requests\Owner\RejectBookingRequest;
use App\Models\Booking;
use App\Models\Machine;
use App\Models\User;
use App\Notifications\BookingActivity;
use App\Services\BookingAvailabilityService;
use App\Services\BookingEligibilityService;
use App\Support\BookingTime;
use Illuminate\Contracts\View\View;
use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BookingRequestController extends Controller
{
    public function __construct(
        private readonly BookingEligibilityService $eligibility,
        private readonly BookingAvailabilityService $availability,
    ) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $bookings = $this->ownedBookingsQuery($user)
            ->with($this->listRelations())
            ->latest('created_at')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('owner.booking-requests', [
            'bookings' => $bookings,
        ]);
    }

    public function accepted(Request $request): View
    {
        $bookings = $this->ownedBookingsQuery($request->user())
            ->whereIn('status', [Booking::STATUS_ACCEPTED, Booking::STATUS_CONFIRMED])
            ->with($this->listRelations())
            ->latest('accepted_at')
            ->latest('required_date')
            ->paginate(15)
            ->withQueryString();

        return view('owner.accepted-bookings', ['bookings' => $bookings]);
    }

    public function ongoing(Request $request): View
    {
        $bookings = $this->ownedBookingsQuery($request->user())
            ->where('status', Booking::STATUS_IN_PROGRESS)
            ->with($this->listRelations())
            ->latest('work_started_at')
            ->latest('required_date')
            ->paginate(15)
            ->withQueryString();

        return view('owner.ongoing-work', ['bookings' => $bookings]);
    }

    public function completed(Request $request): View
    {
        $bookings = $this->ownedBookingsQuery($request->user())
            ->where('status', Booking::STATUS_COMPLETED)
            ->with($this->listRelations())
            ->latest('completion_confirmed_at')
            ->latest('work_completed_at')
            ->paginate(15)
            ->withQueryString();

        return view('owner.completed-work', ['bookings' => $bookings]);
    }

    public function show(Request $request, Booking $booking): View
    {
        Gate::authorize('view', $booking);
        $this->assertOwnerOwnsBooking($request->user(), $booking);

        $booking->loadMissing([
            'machine.company:id,company_name,city,user_id',
            'machine.company.user:id,name,email',
            'buyer:id,name,email',
            'documents',
            'review',
        ]);

        return view('owner.booking-request-show', [
            'booking' => $booking,
        ]);
    }

    public function accept(Request $request, Booking $booking): RedirectResponse
    {
        Gate::authorize('accept', $booking);

        try {
            DB::transaction(function () use ($request, $booking): void {
                // Lock machine first, then booking, to keep a consistent lock order
                // with other capacity-changing booking operations.
                $machineId = Booking::query()->whereKey($booking->getKey())->value('machine_id');
                if ($machineId === null) {
                    throw ValidationException::withMessages(['booking' => 'This booking cannot be accepted because the machine is unavailable.']);
                }

                $machine = Machine::query()->whereKey($machineId)->lockForUpdate()->firstOrFail();
                $machine->loadMissing('company.user');

                /** @var Booking $locked */
                $locked = Booking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
                $locked->setRelation('machine', $machine);

                Gate::authorize('accept', $locked);
                if ($locked->isOverdue()) {
                    throw ValidationException::withMessages(['booking' => 'This booking request has expired.']);
                }

                if ($locked->status !== Booking::STATUS_PENDING) {
                    throw ValidationException::withMessages(['booking' => 'Only pending booking requests can be accepted.']);
                }

                $owner = $request->user();
                if (! $owner instanceof User) {
                    abort(403);
                }

                $buyer = User::query()->whereKey($locked->buyer_id)->first();
                if (! $buyer instanceof User || ! $buyer->isActive() || ! $buyer->isBuyer()) {
                    throw ValidationException::withMessages(['booking' => 'This booking cannot be accepted because the buyer account is no longer eligible.']);
                }

                $eligibility = $this->eligibility->check($buyer, $machine);
                if (! $eligibility['ok']) {
                    throw ValidationException::withMessages(['booking' => $eligibility['error'] ?? 'This booking cannot be accepted.']);
                }

                $ownerCompanyId = $owner->company()->value('id');
                if ($ownerCompanyId === null || (int) $machine->company_id !== (int) $ownerCompanyId) {
                    abort(403);
                }

                $check = $this->availability->validateWindow(
                    $machine,
                    $locked->required_date->toDateString(),
                    (string) $locked->start_time,
                    (string) $locked->end_time,
                    $locked->getKey(),
                    true
                );

                if (! $check['ok']) {
                    throw ValidationException::withMessages(['booking' => implode(' ', $check['errors'])]);
                }

                $locked->status = Booking::STATUS_CONFIRMED;
                $locked->accepted_at = now();
                $locked->cancelled_at = null;
                $locked->cancelled_by = null;
                $locked->cancellation_reason = null;
                $locked->save();
                $buyer?->notify(new BookingActivity($locked, 'The owner accepted and confirmed your booking.'));
            }, 3);
        } catch (QueryException|\PDOException $e) {
            $this->handleConcurrency($e);
        }

        return back()->with('booking_status', 'Booking request accepted and confirmed.');
    }

    public function reject(RejectBookingRequest $request, Booking $booking): RedirectResponse
    {
        Gate::authorize('reject', $booking);

        try {
            DB::transaction(function () use ($request, $booking): void {
                /** @var Booking $locked */
                $locked = Booking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
                $locked->loadMissing('machine');
                Gate::authorize('reject', $locked);
                if ($locked->isOverdue()) {
                    throw ValidationException::withMessages(['booking' => 'This booking request has expired.']);
                }

                if ($locked->status !== Booking::STATUS_PENDING) {
                    throw ValidationException::withMessages(['booking' => 'Only pending booking requests can be rejected.']);
                }

                $owner = $request->user();
                if (! $owner instanceof User) {
                    abort(403);
                }

                $locked->status = Booking::STATUS_REJECTED;
                $locked->cancelled_at = now();
                $locked->cancelled_by = $owner->getKey();
                $locked->cancellation_reason = (string) $request->validated('rejection_reason');
                $locked->save();
                $locked->buyer?->notify(new BookingActivity($locked, 'The owner rejected your booking request.'));
            }, 3);
        } catch (QueryException|\PDOException $e) {
            $this->handleConcurrency($e);
        }

        return back()->with('booking_status', 'Booking request rejected.');
    }

    public function startWork(Request $request, Booking $booking): RedirectResponse
    {
        Gate::authorize('startWork', $booking);

        DB::transaction(function () use ($booking): void {
            /** @var Booking $locked */
            $locked = Booking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
            $locked->loadMissing('machine');
            Gate::authorize('startWork', $locked);

            if ($locked->status !== Booking::STATUS_CONFIRMED) {
                throw ValidationException::withMessages(['booking' => 'Only confirmed bookings can be started.']);
            }

            if ($locked->work_started_at !== null) {
                throw ValidationException::withMessages(['booking' => 'Work has already been started for this booking.']);
            }

            $start = BookingTime::parseStart($locked->required_date->toDateString(), substr((string) $locked->start_time, 0, 5));
            if ($start === null || $start->greaterThan(BookingTime::now())) {
                throw ValidationException::withMessages(['booking' => 'Work cannot start before the scheduled booking start time.']);
            }

            $locked->status = Booking::STATUS_IN_PROGRESS;
            $locked->work_started_at = now();
            $locked->save();
            $locked->buyer?->notify(new BookingActivity($locked, 'The owner started work.'));
        }, 3);

        return back()->with('booking_status', 'Work started.');
    }

    public function finishWork(Request $request, Booking $booking): RedirectResponse
    {
        Gate::authorize('finishWork', $booking);

        DB::transaction(function () use ($booking): void {
            /** @var Booking $locked */
            $locked = Booking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
            $locked->loadMissing('machine');
            Gate::authorize('finishWork', $locked);

            if ($locked->status !== Booking::STATUS_IN_PROGRESS || $locked->work_started_at === null) {
                throw ValidationException::withMessages(['booking' => 'Only in-progress bookings can be marked as finished.']);
            }

            if ($locked->work_completed_at !== null) {
                throw ValidationException::withMessages(['booking' => 'Work has already been marked as finished.']);
            }

            $locked->work_completed_at = now();
            $locked->save();
            $locked->buyer?->notify(new BookingActivity($locked, 'The owner finished work. Please confirm completion.'));
        }, 3);

        return back()->with('booking_status', 'Work marked as finished. Waiting for buyer confirmation.');
    }

    private function ownedBookingsQuery(?User $user)
    {
        $company = $user?->company;

        return Booking::query()
            ->when($company, fn ($q) => $q->whereHas('machine', fn ($mq) => $mq->where('company_id', $company->id)), fn ($q) => $q->whereRaw('1=0'));
    }

    /** @return array<int, mixed> */
    private function listRelations(): array
    {
        return [
            'machine:id,name,machine_code,company_id,hourly_rate',
            'buyer:id,name,email',
        ];
    }

    private function assertOwnerOwnsBooking(?User $user, Booking $booking): void
    {
        if (! $user instanceof User || ! $user->isOwner() || ! $user->isActive()) {
            abort(403);
        }

        $companyId = $user->company()->value('id');
        $owns = $companyId !== null && $booking->machine()->where('company_id', $companyId)->exists();
        if (! $owns) {
            abort(403);
        }
    }

    /**
     * @throws ValidationException
     */
    private function handleConcurrency(QueryException|\PDOException $e): never
    {
        if ((new ConcurrencyErrorDetector)->causedByConcurrencyError($e)) {
            report($e);

            throw ValidationException::withMessages([
                'booking' => 'This booking action could not be completed due to a temporary conflict. Please try again.',
            ]);
        }

        throw $e;
    }
}
