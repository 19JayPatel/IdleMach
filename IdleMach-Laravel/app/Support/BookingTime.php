<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Centralized business clock for the booking domain.
 *
 * Booking dates, weekly schedules, availability exceptions and reserved
 * periods are stored as naive wall-clock values. They are interpreted in this
 * timezone only; application/system timestamps remain in config('app.timezone').
 */
final class BookingTime
{
    /** Format a local schedule value without applying a timezone conversion. */
    public static function display(?string $time): string
    {
        if (! preg_match('/^([01][0-9]|2[0-3]):([0-5][0-9])(?::[0-5][0-9])?$/D', $time ?? '', $parts)) {
            return '';
        }

        $hour = (int) $parts[1];

        return sprintf('%02d:%s %s', $hour % 12 ?: 12, $parts[2], $hour < 12 ? 'AM' : 'PM');
    }

    public static function timezone(): string
    {
        return (string) config('app.booking_timezone');
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone());
    }

    public static function today(): CarbonImmutable
    {
        return self::now()->startOfDay();
    }

    public static function todayString(): string
    {
        return self::today()->toDateString();
    }

    public static function parseDate(string $value): ?CarbonImmutable
    {
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, self::timezone());
        } catch (\Throwable) {
            return null;
        }

        if (! $date || $date->format('Y-m-d') !== $value) {
            return null;
        }

        return $date;
    }

    public static function parseStart(string $date, string $time): ?CarbonImmutable
    {
        if (preg_match('/^(\d{2}):(\d{2})$/', trim($time), $matches) !== 1) {
            return null;
        }

        $day = self::parseDate($date);
        if (! $day) {
            return null;
        }

        $hour = (int) $matches[1];
        $minute = (int) $matches[2];

        if ($hour > 23 || $minute > 59) {
            return null;
        }

        return $day->setTime($hour, $minute, 0);
    }

    public static function isPastStart(string $date, string $time): bool
    {
        $start = self::parseStart($date, $time);

        return $start !== null && $start->lessThan(self::now());
    }

    /**
     * Short user-facing label, e.g. "Asia/Kolkata (IST)".
     */
    public static function label(): string
    {
        $timezone = self::timezone();
        $abbreviation = self::now()->format('T');

        return $abbreviation === '' || $abbreviation === $timezone
            ? $timezone
            : $timezone.' ('.$abbreviation.')';
    }
}
