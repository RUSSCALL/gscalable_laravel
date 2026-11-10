<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Str;

/**
 * Weeks run Monday to Sunday on the employee's own clock, so "this week" and
 * its deadline arrive hours apart in Accra and New York.
 */
class TimesheetWeek
{
    public static function current(string $timezone): CarbonImmutable
    {
        return CarbonImmutable::now($timezone)->startOfWeek(CarbonInterface::MONDAY);
    }

    /** The Monday of the week holding a Y-m-d date, or null when that date does not exist. */
    public static function containing(string $date, string $timezone): ?CarbonImmutable
    {
        try {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone);
        } catch (InvalidFormatException $e) {
            return null;
        }

        return $day && $day->toDateString() === $date ? $day->startOfWeek(CarbonInterface::MONDAY) : null;
    }

    public static function dueAt(CarbonInterface $weekStart, string $timezone): CarbonImmutable
    {
        return CarbonImmutable::parse($weekStart->toDateString(), $timezone)
            ->next(config('timesheets.due_day'))
            ->setTimeFromTimeString(config('timesheets.due_time'));
    }

    // Weeks before someone joined the staff, or before timesheets went live, are never reported missing.
    public static function requiredFrom(CarbonInterface $joinedStaffAt, string $timezone): CarbonImmutable
    {
        $joinedWeek = CarbonImmutable::parse($joinedStaffAt)->setTimezone($timezone)->startOfWeek(CarbonInterface::MONDAY);
        $firstWeek = config('timesheets.first_week');

        return $firstWeek ? $joinedWeek->max(CarbonImmutable::parse($firstWeek, $timezone)) : $joinedWeek;
    }

    /** @return array<int, CarbonImmutable> Monday through Sunday */
    public static function days(CarbonInterface $weekStart): array
    {
        $monday = CarbonImmutable::parse($weekStart->toDateString());

        return array_map(fn ($offset) => $monday->addDays($offset), range(0, 6));
    }

    // "Nov 2 – 8, 2026", "Oct 26 – Nov 1, 2026", "Dec 28, 2026 – Jan 3, 2027"
    public static function label(CarbonInterface $weekStart): string
    {
        $start = CarbonImmutable::parse($weekStart->toDateString());
        $end = $start->addDays(6);

        if ($start->year !== $end->year) {
            return $start->format('M j, Y') . ' – ' . $end->format('M j, Y');
        }

        return $start->format('M j') . ' – ' . $end->format($start->month === $end->month ? 'j, Y' : 'M j, Y');
    }

    // "Accra" for Africa/Accra, "New York" for America/New_York.
    public static function place(string $timezone): string
    {
        return str_replace('_', ' ', Str::afterLast($timezone, '/'));
    }
}
