<?php

namespace App\Http\Controllers\Buyer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Buyer\CancelBookingRequest;
use App\Http\Requests\Buyer\CheckMachineAvailabilityRequest;
use App\Http\Requests\Buyer\ConfirmBookingCompletionRequest;
use App\Http\Requests\Buyer\StoreBookingRequest;
use App\Models\Booking;
use App\Models\Machine;
use App\Models\User;
use App\Notifications\BookingActivity;
use App\Services\BookingAvailabilityService;
use App\Services\BookingDocumentStorage;
use App\Services\BookingEligibilityService;
use App\Services\BookingPricingService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    public function __construct(
        private readonly BookingEligibilityService $eligibility,
        private readonly BookingAvailabilityService $availability,
        private readonly BookingPricingService $pricing,
        private readonly BookingDocumentStorage $documentStorage,
    ) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $bookings = Booking::query()
            ->where('buyer_id', $user->getKey())
            ->with([
                'machine:id,name,machine_type,company_id,hourly_rate',
                'machine.company:id,company_name,city',
                'machine.images' => fn ($q) => $q->ordered(),
            ])
            ->latest('created_at')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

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

        return view('buyer.booking-requests', [
            'bookings' => $bookings,
            'statusCounts' => $statusCounts,
            'awaitingConfirmationCount' => $awaitingConfirmationCount,
            'activeInProgressCount' => $activeInProgressCount,
        ]);
    }

    public function accepted(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $bookings = Booking::query()
            ->where('buyer_id', $user->getKey())
            ->whereIn('status', [Booking::STATUS_ACCEPTED, Booking::STATUS_CONFIRMED])
            ->with([
                'machine:id,name,machine_type,company_id,hourly_rate',
                'machine.company:id,company_name,city',
                'machine.images' => fn ($q) => $q->ordered(),
            ])
            ->latest('accepted_at')
            ->latest('required_date')
            ->paginate(10)
            ->withQueryString();

        $statusCounts = Booking::query()
            ->where('buyer_id', $user->getKey())
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return view('buyer.accepted-bookings', [
            'bookings' => $bookings,
            'statusCounts' => $statusCounts,
        ]);
    }

    public function ongoing(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $base = Booking::query()->where('buyer_id', $user->getKey())->where('status', Booking::STATUS_IN_PROGRESS);

        $awaitingConfirmationCount = (clone $base)
            ->whereNotNull('work_completed_at')
            ->whereNull('completion_confirmed_at')
            ->count();

        $bookings = (clone $base)
            ->with([
                'machine:id,name,machine_type,company_id,hourly_rate',
                'machine.company:id,company_name,city',
                'machine.images' => fn ($q) => $q->ordered(),
            ])
            ->latest('work_started_at')
            ->latest('required_date')
            ->paginate(10)
            ->withQueryString();

        return view('buyer.ongoing-work', [
            'bookings' => $bookings,
            'awaitingConfirmationCount' => $awaitingConfirmationCount,
        ]);
    }

    public function completed(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $bookings = Booking::query()
            ->where('buyer_id', $user->getKey())
            ->where('status', Booking::STATUS_COMPLETED)
            ->with([
                'review',
                'machine:id,name,machine_type,company_id,hourly_rate',
                'machine.company:id,company_name,city',
                'machine.images' => fn ($q) => $q->ordered(),
            ])
            ->latest('completion_confirmed_at')
            ->latest('work_completed_at')
            ->paginate(10)
            ->withQueryString();

        return view('buyer.completed-bookings', ['bookings' => $bookings]);
    }

    public function show(Request $request, Booking $booking): View
    {
        Gate::authorize('view', $booking);

        $booking->loadMissing([
            'machine.company',
            'machine.images' => fn ($q) => $q->ordered(),
            'documents',
            'review',
        ]);

        return view('buyer.booking-details', [
            'booking' => $booking,
        ]);
    }

    public function checkAvailability(CheckMachineAvailabilityRequest $request, Machine $machine): JsonResponse
    {
        $buyer = $request->user();
        if (! $buyer instanceof User) {
            abort(403);
        }

        $machine->loadMissing('company.user');
        $eligibility = $this->eligibility->check($buyer, $machine);
        if (! $eligibility['ok']) {
            return response()->json([
                'available' => false,
                'message' => $eligibility['error'],
            ], 422);
        }

        $date = (string) $request->validated('required_date');
        $start = (string) $request->validated('start_time');
        $end = (string) $request->validated('end_time');

        $result = $this->availability->validateWindow($machine, $date, $start, $end);
        if (! $result['ok']) {
            return response()->json([
                'available' => false,
                'message' => implode(' ', $result['errors']),
                'errors' => $result['errors'],
            ], 422);
        }

        $pricing = $this->pricing->calculate($machine, (float) $result['duration_hours']);

        return response()->json([
            'available' => true,
            'message' => 'Selected time is available for this machine.',
            'duration_hours' => $pricing['hours'],
            'hourly_rate' => $pricing['hourly_rate'],
            'total_amount' => $pricing['total_amount'],
        ]);
    }

    public function store(StoreBookingRequest $request, Machine $machine): RedirectResponse
    {
        /** @var User $buyer */
        $buyer = $request->user();
        $validated = $request->validated();
        $documents = $request->file('documents') ?? [];
        $paths = [];
        $committed = false;

        try {
            foreach ($documents as $index => $document) {
                $paths[$index] = $this->documentStorage->stage($document);
            }

            $booking = DB::transaction(function () use ($buyer, $machine, $validated, $documents, $paths): Booking {
                $lockedMachine = Machine::query()
                    ->whereKey($machine->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedMachine->loadMissing('company.user');
                $eligibility = $this->eligibility->check($buyer, $lockedMachine);
                if (! $eligibility['ok']) {
                    throw ValidationException::withMessages(['machine' => $eligibility['error']]);
                }

                $date = (string) $validated['required_date'];
                $start = $this->normalizeTime((string) $validated['start_time']);
                $end = $this->normalizeTime((string) $validated['end_time']);

                $availability = $this->availability->validateWindow($lockedMachine, $date, $start, $end, null, true);
                if (! $availability['ok']) {
                    throw ValidationException::withMessages(['start_time' => implode(' ', $availability['errors'])]);
                }

                $pricing = $this->pricing->calculate($lockedMachine, (float) $availability['duration_hours']);

                $duplicate = Booking::query()
                    ->where('buyer_id', $buyer->getKey())
                    ->where('machine_id', $lockedMachine->getKey())
                    ->whereDate('required_date', $date)
                    ->where('start_time', $start)
                    ->where('end_time', $end)
                    ->lockForUpdate()
                    ->get(['id', 'status'])
                    ->first(fn (Booking $b) => $this->availability->isBindingStatus($b->status));

                if ($duplicate) {
                    throw ValidationException::withMessages(['start_time' => 'You already have an active booking request for this machine and time.']);
                }

                $booking = new Booking;
                $booking->machine_id = $lockedMachine->getKey();
                $booking->buyer_id = $buyer->getKey();
                $booking->booking_number = $this->generateBookingNumber();
                $booking->required_date = $date;
                $booking->start_time = $start;
                $booking->end_time = $end;
                $booking->required_hours = $pricing['hours'];
                $booking->work_description = $validated['work_description'];
                $booking->material = $validated['material'] ?? null;
                $booking->quantity = $validated['quantity'] ?? null;
                $booking->special_requirements = $validated['special_requirements'] ?? null;
                $booking->hourly_rate = $pricing['hourly_rate'];
                $booking->total_amount = $pricing['total_amount'];
                $booking->status = Booking::STATUS_PENDING;
                $booking->save();

                foreach ($documents as $index => $document) {
                    $this->documentStorage->attach($booking, $document, $paths[$index]);
                }
                $lockedMachine->company->user?->notify(new BookingActivity($booking, 'A buyer submitted a booking request.'));

                return $booking;
            }, 3);
            $committed = true;
        } catch (QueryException|\PDOException $e) {
            $this->handleConcurrency($e, 'start_time');
        } finally {
            if (! $committed) {
                foreach ($paths as $path) {
                    $this->documentStorage->discard($path);
                }
            }
        }

        return redirect()
            ->route('buyer.booking-requests.show', $booking)
            ->with('booking_status', 'Booking request submitted successfully. The owner will review your request.');
    }

    public function cancel(CancelBookingRequest $request, Booking $booking): RedirectResponse
    {
        Gate::authorize('cancel', $booking);

        try {
            DB::transaction(function () use ($request, $booking): void {
                // Lock machine first, then booking, so capacity-changing actions
                // share the same lock order as the owner acceptance path.
                $machineId = Booking::query()->whereKey($booking->getKey())->value('machine_id');
                if ($machineId === null) {
                    throw ValidationException::withMessages(['booking' => 'This booking cannot be cancelled because the machine is unavailable.']);
                }

                Machine::query()->whereKey($machineId)->lockForUpdate()->firstOrFail();

                /** @var Booking $locked */
                $locked = Booking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
                Gate::authorize('cancel', $locked);

                if ($locked->isOverdue()) {
                    throw ValidationException::withMessages(['booking' => 'This booking request has expired.']);
                }
                if ($locked->status !== Booking::STATUS_PENDING) {
                    throw ValidationException::withMessages(['booking' => 'Only pending booking requests can be cancelled.']);
                }

                $buyer = $request->user();
                if (! $buyer instanceof User) {
                    abort(403);
                }

                $locked->status = Booking::STATUS_CANCELLED;
                $locked->cancelled_at = now();
                $locked->cancelled_by = $buyer->getKey();
                $locked->save();
                $locked->machine->company->user?->notify(new BookingActivity($locked, 'The buyer cancelled the booking request.'));
            }, 3);
        } catch (QueryException|\PDOException $e) {
            $this->handleConcurrency($e);
        }

        return back()->with('booking_status', 'Booking request cancelled.');
    }

    public function confirmCompletion(ConfirmBookingCompletionRequest $request, Booking $booking): RedirectResponse
    {
        Gate::authorize('confirmCompletion', $booking);

        try {
            DB::transaction(function () use ($booking): void {
                /** @var Booking $locked */
                $locked = Booking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
                Gate::authorize('confirmCompletion', $locked);

                if ($locked->status !== Booking::STATUS_IN_PROGRESS || $locked->work_completed_at === null) {
                    throw ValidationException::withMessages(['booking' => 'Completion can only be confirmed after the owner marks the work as finished.']);
                }

                if ($locked->completion_confirmed_at !== null) {
                    throw ValidationException::withMessages(['booking' => 'This booking has already been confirmed as completed.']);
                }

                $locked->status = Booking::STATUS_COMPLETED;
                $locked->completion_confirmed_at = now();
                $locked->save();
                $locked->machine->company->user?->notify(new BookingActivity($locked, 'The buyer confirmed completion.'));
            }, 3);
        } catch (QueryException|\PDOException $e) {
            $this->handleConcurrency($e);
        }

        return back()->with('booking_status', 'Completion confirmed. Booking marked as completed.');
    }

    private function normalizeTime(string $value): string
    {
        $t = $this->availability->normalizeTime($value);

        return $t ?? $value;
    }

    private function generateBookingNumber(): string
    {
        for ($i = 0; $i < 20; $i++) {
            $number = 'BK-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
            if (! Booking::query()->where('booking_number', $number)->exists()) {
                return $number;
            }
        }

        return 'BK-'.now()->format('YmdHis').'-'.strtoupper(Str::random(4));
    }

    /**
     * @throws ValidationException
     */
    private function handleConcurrency(QueryException|\PDOException $e, string $field = 'booking'): never
    {
        if ((new ConcurrencyErrorDetector)->causedByConcurrencyError($e)) {
            report($e);

            throw ValidationException::withMessages([
                $field => 'This booking action could not be completed due to a temporary conflict. Please try again.',
            ]);
        }

        throw $e;
    }
}
