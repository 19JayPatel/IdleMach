<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Machine;
use App\Models\MachineAvailabilityException;
use App\Models\MachineReservedPeriod;
use App\Support\BookingTime;
use Carbon\CarbonImmutable;

class BookingAvailabilityService
{
    /** @var list<string> */
    public const BINDING_BOOKING_STATUSES = Booking::BINDING_STATUSES;

    /** @var list<string> */
    public const NON_BINDING_BOOKING_STATUSES = Booking::NON_BINDING_STATUSES;

    public function isBindingStatus(mixed $status): bool
    {
        return Booking::isCapacityBindingStatus($status);
    }

    /**
     * @return array{ok:bool,errors:list<string>,duration_hours?:float}
     */
    public function validateWindow(
        Machine $machine,
        string $date,
        string $startTime,
        string $endTime,
        ?int $ignoreBookingId = null,
        bool $lockForCheck = false
    ): array {
        $errors = [];

        $start = $this->normalizeTime($startTime);
        $end = $this->normalizeTime($endTime);
        if ($start === null || $end === null) {
            return ['ok' => false, 'errors' => ['Start time and end time must be valid times.']];
        }
        if ($start >= $end) {
            return ['ok' => false, 'errors' => ['End time must be after start time.']];
        }

        $dateObj = $this->parseDate($date);
        if (! $dateObj) {
            return ['ok' => false, 'errors' => ['Booking date is invalid.']];
        }

        $durationHours = $this->durationHours($start, $end);
        if ($durationHours <= 0) {
            return ['ok' => false, 'errors' => ['Booking duration must be greater than zero.']];
        }

        if (! $this->isWithinAllowedSchedule($machine, $dateObj, $start, $end, $lockForCheck)) {
            $errors[] = 'The selected time is outside the machine\'s available schedule for that date.';
        }

        if ($this->conflictsWithReservedPeriod($machine, $date, $start, $end, $lockForCheck)) {
            $errors[] = 'The selected time conflicts with a reserved period for this machine.';
        }

        if ($this->conflictsWithBooking($machine, $date, $start, $end, $ignoreBookingId, $lockForCheck)) {
            $errors[] = 'The selected time conflicts with an existing booking request or booking.';
        }

        return [
            'ok' => $errors === [],
            'errors' => $errors,
            'duration_hours' => $durationHours,
        ];
    }

    public function durationHours(string $startTime, string $endTime): float
    {
        $start = $this->toSeconds($this->normalizeTime($startTime) ?? '00:00:00');
        $end = $this->toSeconds($this->normalizeTime($endTime) ?? '00:00:00');
        if ($start === null || $end === null || $end <= $start) {
            return 0.0;
        }

        return round(($end - $start) / 3600, 2);
    }

    public function normalizeTime(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^(\d{2}):(\d{2})(?::(\d{2}))?$/', $value, $m) !== 1) {
            return null;
        }
        $h = (int) $m[1];
        $min = (int) $m[2];
        $s = (int) ($m[3] ?? '00');
        if ($h < 0 || $h > 23 || $min < 0 || $min > 59 || $s < 0 || $s > 59) {
            return null;
        }

        return sprintf('%02d:%02d:%02d', $h, $min, $s);
    }

    public function parseDate(string $value): ?CarbonImmutable
    {
        return BookingTime::parseDate($value);
    }

    private function isWithinAllowedSchedule(Machine $machine, CarbonImmutable $date, string $start, string $end, bool $lockForCheck): bool
    {
        $available = $this->availableIntervalsForDate($machine, $date, $lockForCheck);
        $startSec = $this->toSeconds($start);
        $endSec = $this->toSeconds($end);
        if ($startSec === null || $endSec === null) {
            return false;
        }

        foreach ($available as [$aStart, $aEnd]) {
            if ($aStart <= $startSec && $endSec <= $aEnd) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{0:int,1:int}>
     */
    private function availableIntervalsForDate(Machine $machine, CarbonImmutable $date, bool $lockForCheck): array
    {
        $dayOfWeek = $date->dayOfWeekIso; // 1=Mon..7=Sun

        $scheduleQuery = $machine->weeklySchedules()
            ->where('day_of_week', $dayOfWeek)
            ->where('is_active', true);
        if ($lockForCheck) {
            $scheduleQuery->lockForUpdate();
        }
        $schedules = $scheduleQuery->get(['start_time', 'end_time']);

        $exceptionQuery = $machine->availabilityExceptions()->where('exception_date', '>=', $date->toDateString())
            ->where('exception_date', '<', $date->addDay()->toDateString())
            ->orderBy('id');
        if ($lockForCheck) {
            $exceptionQuery->lockForUpdate();
        }
        $exceptions = $exceptionQuery->get(['exception_type', 'start_time', 'end_time']);

        return $this->scheduleIntervals($schedules, $exceptions);
    }

    private function scheduleIntervals(iterable $schedules, iterable $exceptions): array
    {
        $intervals = [];
        foreach ($schedules as $row) {
            $s = $this->normalizeTime($row->start_time);
            $e = $this->normalizeTime($row->end_time);
            if ($s === null || $e === null || $s >= $e) {
                continue;
            }
            $intervals[] = [$this->toSeconds($s), $this->toSeconds($e)];
        }
        $intervals = $this->mergeIntervals($intervals);

        // Apply exceptions. If multiple exist (shouldn't per controller), apply deterministically by id order already not guaranteed;
        // but controller prevents duplicates. Handle all anyway.
        foreach ($exceptions as $ex) {
            $type = (string) $ex->exception_type;
            $s = $this->normalizeTime($ex->start_time);
            $e = $this->normalizeTime($ex->end_time);
            $exInterval = ($s !== null && $e !== null && $s < $e) ? [[$this->toSeconds($s), $this->toSeconds($e)]] : [];

            $intervals = match ($type) {
                MachineAvailabilityException::TYPE_CLOSED => [],
                MachineAvailabilityException::TYPE_REPLACE_HOURS => $exInterval,
                MachineAvailabilityException::TYPE_ADDITIONAL_HOURS => $this->mergeIntervals(array_merge($intervals, $exInterval)),
                MachineAvailabilityException::TYPE_UNAVAILABLE_PERIOD => $exInterval === []
                    ? []
                    : $this->subtractIntervals($intervals, $exInterval[0][0], $exInterval[0][1]),
                default => [], // unknown type => conservative
            };
        }

        return $intervals;
    }

    /** Return disjoint capacity categories in seconds, with downtime taking precedence. */
    public function weeklyCapacity(Machine $machine, CarbonImmutable $week): array
    {
        $scheduled = $unavailable = $booked = $available = 0;
        $duration = static fn ($ranges) => array_sum(array_column($ranges, 1)) - array_sum(array_column($ranges, 0));
        for ($day = 1; $day <= 7; $day++) {
            $date = $week->addDays($day - 1)->toDateString();
            $shifts = $machine->weeklySchedules->where('is_active', true)->where('day_of_week', $day);
            $exceptions = $machine->availabilityExceptions->filter(fn ($e) => $e->exception_date->toDateString() === $date)
                ->sortBy('id')->values();
            $base = $this->scheduleIntervals($shifts, $exceptions->whereIn('exception_type', [
                MachineAvailabilityException::TYPE_REPLACE_HOURS, MachineAvailabilityException::TYPE_ADDITIONAL_HOURS,
            ]));
            $open = $this->scheduleIntervals($shifts, $exceptions);
            $scheduled += $duration($base);
            foreach ($machine->reservedPeriods as $period) {
                if ($period->status === 'active' && $period->reserved_date->toDateString() === $date) {
                    $open = $this->removeWindow($open, $period);
                }
            }
            $net = $duration($open);
            $unavailable += max(0, $duration($base) - $net);
            foreach ($machine->bookings as $booking) {
                if ($booking->required_date->toDateString() === $date && $this->isBindingStatus($booking->status)) {
                    $open = $this->removeWindow($open, $booking);
                }
            }
            $booked += $net - $duration($open);
            $available += $duration($open);
        }

        return compact('scheduled', 'unavailable', 'booked', 'available');
    }

    private function removeWindow(array $ranges, Booking|MachineReservedPeriod $row): array
    {
        $start = $this->toSeconds($this->normalizeTime($row->start_time));
        $end = $this->toSeconds($this->normalizeTime($row->end_time));

        return $start === null || $end === null ? [] : $this->subtractIntervals($ranges, $start, $end);
    }

    private function conflictsWithReservedPeriod(Machine $machine, string $date, string $start, string $end, bool $lockForCheck): bool
    {
        $query = $machine->reservedPeriods()
            ->where('reserved_date', '>=', $date)
            ->where('reserved_date', '<', BookingTime::parseDate($date)->addDay()->toDateString())
            ->where('status', 'active');
        if ($lockForCheck) {
            $query->lockForUpdate();
        }

        $periods = $query->get(['start_time', 'end_time']);
        foreach ($periods as $p) {
            $ps = $this->normalizeTime($p->start_time);
            $pe = $this->normalizeTime($p->end_time);
            if ($ps === null || $pe === null) {
                return true; // conservative
            }
            if ($ps < $end && $pe > $start) {
                return true;
            }
        }

        return false;
    }

    private function conflictsWithBooking(Machine $machine, string $date, string $start, string $end, ?int $ignoreBookingId, bool $lockForCheck): bool
    {
        $query = $machine->bookings()->where('required_date', '>=', $date)
            ->where('required_date', '<', BookingTime::parseDate($date)->addDay()->toDateString());
        if ($ignoreBookingId !== null) {
            $query->whereKeyNot($ignoreBookingId);
        }
        if ($lockForCheck) {
            $query->lockForUpdate();
        }

        $bookings = $query->get(['id', 'status', 'start_time', 'end_time']);
        foreach ($bookings as $booking) {
            if (! $this->isBindingStatus($booking->status)) {
                continue;
            }
            $bs = $this->normalizeTime($booking->start_time);
            $be = $this->normalizeTime($booking->end_time);
            if ($bs === null || $be === null) {
                return true; // conservative
            }
            if ($bs < $end && $be > $start) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{0:int|null,1:int|null}>  $intervals
     * @return list<array{0:int,1:int}>
     */
    private function mergeIntervals(array $intervals): array
    {
        $clean = [];
        foreach ($intervals as [$s, $e]) {
            if (is_int($s) && is_int($e) && $e > $s) {
                $clean[] = [$s, $e];
            }
        }
        usort($clean, fn ($a, $b) => $a[0] <=> $b[0]);
        $merged = [];
        foreach ($clean as [$s, $e]) {
            if ($merged === [] || $s > $merged[array_key_last($merged)][1]) {
                $merged[] = [$s, $e];

                continue;
            }
            $last = array_key_last($merged);
            $merged[$last][1] = max($merged[$last][1], $e);
        }

        return $merged;
    }

    /**
     * @param  list<array{0:int,1:int}>  $intervals
     * @return list<array{0:int,1:int}>
     */
    private function subtractIntervals(array $intervals, int $cutStart, int $cutEnd): array
    {
        if ($cutEnd <= $cutStart) {
            return $this->mergeIntervals($intervals);
        }
        $out = [];
        foreach ($this->mergeIntervals($intervals) as [$s, $e]) {
            if ($cutEnd <= $s || $cutStart >= $e) {
                $out[] = [$s, $e];

                continue;
            }
            if ($cutStart > $s) {
                $out[] = [$s, $cutStart];
            }
            if ($cutEnd < $e) {
                $out[] = [$cutEnd, $e];
            }
        }

        return $this->mergeIntervals($out);
    }

    private function toSeconds(?string $time): ?int
    {
        $time = $this->normalizeTime($time);
        if ($time === null) {
            return null;
        }
        [$h, $m, $s] = array_map('intval', explode(':', $time));

        return ($h * 3600) + ($m * 60) + $s;
    }
}
