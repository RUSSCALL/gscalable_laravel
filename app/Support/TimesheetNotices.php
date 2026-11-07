<?php

namespace App\Support;

use App\Models\Role;
use App\Models\RoleChange;
use App\Models\Timesheet;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The timesheet notices at the top of a staff member's dashboard, worked out
 * live from their recent weeks rather than stored.
 */
class TimesheetNotices
{
    // Older gaps are left to the approver, so the list stays short.
    private const LOOKBACK_WEEKS = 4;

    private const ORDER = ['danger' => 0, 'warning' => 1, 'info' => 2, 'success' => 3];

    /** @return array<int, array{tone: string, icon: string, message: string, url: string, action: string}> */
    public static function for(User $user): array
    {
        $timezone = $user->timesheetTimezone();
        $current = TimesheetWeek::current($timezone);
        $requiredFrom = self::requiredFrom($user, $timezone);
        $place = TimesheetWeek::place($timezone);

        $weeks = collect(range(0, self::LOOKBACK_WEEKS))
            ->map(fn ($back) => $current->subWeeks($back))
            ->filter(fn ($week) => $week->gte($requiredFrom));

        $timesheets = $user->timesheets()
            ->with('reviewer:id,name')
            ->where(fn ($query) => $query
                ->whereIn('week_start', $weeks->map->toDateString()->all())
                ->orWhere('status', 'returned'))
            ->get()
            ->keyBy(fn ($timesheet) => $timesheet->week_start->toDateString());

        $notices = [];

        if (! $user->timezone) {
            $notices[] = self::notice('info', 'bi-globe2', 'Set your time zone so timesheet deadlines match your local time.',
                route('timesheets.timezone'), 'Set time zone');
        }

        foreach ($weeks as $week) {
            $timesheet = $timesheets->get($week->toDateString());
            $label = TimesheetWeek::label($week);
            $url = route('timesheets.week', $week->toDateString());
            $dueAt = TimesheetWeek::dueAt($week, $timezone);
            $due = $dueAt->format('l, M j \a\t g:i A') . ' ' . $place . ' time';

            switch ($timesheet->status ?? 'draft') {
                case 'draft':
                    if ($dueAt->isPast()) {
                        $notices[] = self::notice('danger', 'bi-exclamation-triangle', "Your timesheet for {$label} is overdue. It was due {$due}.", $url, 'Submit now');
                    } else {
                        $entered = $timesheet && $timesheet->total_hours > 0
                            ? Timesheet::formatHours($timesheet->total_hours) . ' hrs entered so far.'
                            : 'Nothing entered yet.';
                        $soon = $dueAt->diffInHours(CarbonImmutable::now(), true) < 24;
                        $notices[] = self::notice($soon ? 'warning' : 'info', 'bi-alarm', "Your timesheet for {$label} is due {$due}. {$entered}",
                            $url, $timesheet ? 'Continue' : 'Start timesheet');
                    }
                    break;

                case 'submitted':
                    if ($week->eq($current)) {
                        $notices[] = self::notice('info', 'bi-hourglass-split', "Your timesheet for {$label} is submitted and waiting for approval.", $url, 'View');
                    }
                    break;

                case 'approved':
                    if ($timesheet->reviewed_at?->gt(now()->subDays(7))) {
                        $notices[] = self::notice('success', 'bi-check-circle', "Your timesheet for {$label} was approved.", $url, 'View');
                    }
                    break;
            }
        }

        foreach ($timesheets->where('status', 'returned')->sortByDesc('week_start') as $timesheet) {
            $by = $timesheet->reviewer ? ' by ' . $timesheet->reviewer->name : '';
            $reason = $timesheet->review_note ? ': “' . $timesheet->review_note . '”' : '.';
            $notices[] = self::notice('danger', 'bi-arrow-counterclockwise', 'Your timesheet for ' . TimesheetWeek::label($timesheet->week_start) . " was returned{$by}{$reason}",
                route('timesheets.week', $timesheet->week_start->toDateString()), 'Fix and resubmit');
        }

        // PHP's sort is stable, so each tone keeps its newest-week-first order.
        usort($notices, fn ($a, $b) => self::ORDER[$a['tone']] <=> self::ORDER[$b['tone']]);

        return $notices;
    }

    // Weeks before someone joined the staff, or before timesheets went live, are never reported missing.
    private static function requiredFrom(User $user, string $timezone): CarbonImmutable
    {
        $joinedAt = RoleChange::where('user_id', $user->id)
            ->whereIn('to_role', Role::STAFF)
            ->where(fn ($query) => $query->whereNull('from_role')->orWhereNotIn('from_role', Role::STAFF))
            ->latest('id')
            ->value('created_at') ?? $user->created_at;

        $joinedWeek = CarbonImmutable::parse($joinedAt)->setTimezone($timezone)->startOfWeek(CarbonInterface::MONDAY);
        $firstWeek = config('timesheets.first_week');

        return $firstWeek ? $joinedWeek->max(CarbonImmutable::parse($firstWeek, $timezone)) : $joinedWeek;
    }

    private static function notice(string $tone, string $icon, string $message, string $url, string $action): array
    {
        return compact('tone', 'icon', 'message', 'url', 'action');
    }
}
