<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Machine;
use App\Notifications\BookingActivity;
use App\Services\BookingAvailabilityService;
use App\Services\BookingEligibilityService;
use App\Services\BookingPricingService;
use App\Support\BookingTime;
use App\Support\ConcurrencyErrorDetector;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RescheduleController extends Controller
{
    public function __construct(
        private BookingAvailabilityService $availability,
        private BookingPricingService $pricing,
        private BookingEligibilityService $eligibility,
    ) {}

    public function store(Request $request, Booking $booking)
    {
        Gate::authorize('view', $booking);
        $input = $request->validate([
            'required_date' => 'required|date_format:Y-m-d',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
        ], [
            'start_time.date_format' => 'Select a valid start time.',
            'end_time.date_format' => 'Select a valid end time.',
        ]);

        return $this->change($booking, function (Booking $locked) use ($input) {
            $this->ensure(! $locked->proposal, 'A proposal is already awaiting review.');
            $this->ensure($locked->required_date->toDateString() !== $input['required_date']
                || substr($locked->start_time, 0, 5) !== $input['start_time']
                || substr($locked->end_time, 0, 5) !== $input['end_time'], 'Choose a different time.');
            $locked->proposal = [
                'id' => (string) Str::uuid(),
                'requested_at' => now(),
                'schedule' => $this->quote($locked, $input),
            ];

            return 'Schedule change requested. The original time remains confirmed.';
        });
    }

    public function decide(Request $request, Booking $booking, string $proposal)
    {
        Gate::authorize('view', $booking);
        $decision = $request->validate(['decision' => 'required|in:accept,reject'])['decision'];

        return $this->change($booking, function (Booking $locked) use ($proposal, $decision) {
            $pending = $locked->proposal;
            $this->ensure(($pending['id'] ?? null) === $proposal, 'This proposal is no longer open.');
            $original = $locked->only(['start_time', 'end_time', 'required_hours', 'hourly_rate', 'total_amount']);
            $original['required_date'] = $locked->required_date->toDateString();
            if ($decision === 'accept') {
                $quote = $this->quote($locked, $pending['schedule']);
                $this->ensure($quote['hourly_rate'] === $pending['schedule']['hourly_rate'], 'Rate changed. Reject and request a new estimate.');
                $locked->forceFill($quote);
            }
            $history = $locked->schedule_history ?? [];
            $history[] = $pending + ['original' => $original, 'decision' => $decision, 'decided_at' => now()];
            $locked->schedule_history = $history;
            $locked->proposal = null;

            return $decision === 'accept' ? 'Schedule change accepted.' : 'Schedule change rejected. Original time retained.';
        });
    }

    private function change(Booking $booking, callable $apply)
    {
        try {
            $message = DB::transaction(function () use ($booking, $apply) {
                $machine = Machine::lockForUpdate()->findOrFail($booking->machine_id);
                $locked = Booking::where('machine_id', $machine->id)->lockForUpdate()->findOrFail($booking->id);
                $locked->setRelation('machine', $machine);
                Gate::authorize('view', $locked);
                $this->ensure($locked->canReschedule(), 'Only confirmed bookings before their start can be changed.');
                $message = $apply($locked);
                $locked->save();
                foreach ([$locked->buyer, $machine->company->user] as $user) {
                    $user?->notify(new BookingActivity($locked, $message));
                }

                return $message;
            }, 3);
        } catch (QueryException|\PDOException $e) {
            $this->handleConcurrency($e);
        }

        return back()->with('booking_status', $message);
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

    private function quote(Booking $booking, array $input): array
    {
        $date = $input['required_date'];
        $start = $input['start_time'];
        $end = $input['end_time'];
        $this->ensure(BookingTime::parseStart($date, $start)?->gt(BookingTime::now()) === true, 'Select a future start time.');
        $eligibility = $this->eligibility->check($booking->buyer, $booking->machine);
        $this->ensure($eligibility['ok'], $eligibility['error'] ?? 'Booking unavailable.');
        $check = $this->availability->validateWindow($booking->machine, $date, $start, $end, $booking->id, true);
        $this->ensure($check['ok'], implode(' ', $check['errors']));
        $price = $this->pricing->calculate($booking->machine, $check['duration_hours']);

        return [
            'required_date' => $date, 'start_time' => $start, 'end_time' => $end,
            'required_hours' => $price['hours'], 'hourly_rate' => $price['hourly_rate'], 'total_amount' => $price['total_amount'],
        ];
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['booking' => $message]);
        }
    }
}
