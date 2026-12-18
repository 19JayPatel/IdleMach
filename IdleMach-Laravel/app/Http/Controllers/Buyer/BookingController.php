<?php

namespace App\Http\Controllers\Buyer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Buyer\CheckMachineAvailabilityRequest;
use App\Http\Requests\Buyer\StoreBookingRequest;
use App\Models\Booking;
use App\Models\Machine;
use App\Models\User;
use App\Services\BookingAvailabilityService;
use App\Services\BookingEligibilityService;
use App\Services\BookingPricingService;
use Illuminate\Contracts\View\View;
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

        $statusCounts = Booking::query()
            ->where('buyer_id', $user->getKey())
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return view('buyer.booking-requests', [
            'bookings' => $bookings,
            'statusCounts' => $statusCounts,
        ]);
    }

    public function show(Request $request, Booking $booking): View
    {
        Gate::authorize('view', $booking);

        $booking->loadMissing([
            'machine.company',
            'machine.images' => fn ($q) => $q->ordered(),
            'documents',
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

        try {
            $booking = DB::transaction(function () use ($buyer, $machine, $validated): Booking {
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

            $booking = new Booking();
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
            $booking->status = 'pending';
            $booking->save();

            return $booking;
        }, 3);
        } catch (\Illuminate\Database\QueryException|\PDOException $e) {
            if ((new \Illuminate\Database\ConcurrencyErrorDetector())->causedByConcurrencyError($e)) {
                report($e);

                throw ValidationException::withMessages([
                    'start_time' => 'This time slot could not be confirmed due to a temporary conflict. Please try again.',
                ]);
            }

            throw $e;
        }

        return redirect()
            ->route('buyer.booking-requests.show', $booking)
            ->with('booking_status', 'Booking request submitted successfully. The owner will review your request.');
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
}
