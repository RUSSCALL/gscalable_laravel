<?php

namespace App\Support;

use App\Models\Role;
use App\Models\RoleChange;
use App\Models\Timesheet;
use App\Models\TimesheetReminder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Where every staff member stands for their current and previous week, each
 * on their own clock. Feeds the approvals dashboard and the automatic reminders.
 */
class StaffTimesheets
{
    /**
     * One entry per staff member per required week, current week first.
     *
     * @return Collection<int, array{user: User, week: CarbonImmutable, current: bool, timesheet: ?Timesheet, submitted: bool, due_at: CarbonImmutable, overdue: bool, reminded_at: ?Carbon}>
     */
    public static function recentWeeks(): Collection
    {
        $staff = User::staff()->with('role')->orderBy('name')->get();
        $ids = $staff->modelKeys();
        // Two weeks back covers last week in every time zone.
        $since = now()->subDays(15)->toDateString();

        $timesheets = Timesheet::whereIn('user_id', $ids)->where('week_start', '>=', $since)->get()
            ->keyBy(fn ($timesheet) => $timesheet->user_id . '|' . $timesheet->week_start->toDateString());

        $remindedAt = TimesheetReminder::whereIn('user_id', $ids)->where('week_start', '>=', $since)
            ->selectRaw('user_id, week_start, max(created_at) as reminded_at')
            ->groupBy('user_id', 'week_start')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->user_id . '|' . $row->week_start->toDateString() => Carbon::parse($row->reminded_at)]);

        // Same rule as User::joinedStaffAt, in one query for everyone.
        $joinedAt = RoleChange::whereIn('user_id', $ids)
            ->whereIn('to_role', Role::STAFF)
            ->where(fn ($query) => $query->whereNull('from_role')->orWhereNotIn('from_role', Role::STAFF))
            ->groupBy('user_id')
            ->selectRaw('user_id, max(created_at) as joined_at')
            ->pluck('joined_at', 'user_id');

        return $staff->flatMap(function (User $user) use ($timesheets, $remindedAt, $joinedAt) {
            $timezone = $user->timesheetTimezone();
            $current = TimesheetWeek::current($timezone);
            $requiredFrom = TimesheetWeek::requiredFrom(
                isset($joinedAt[$user->id]) ? Carbon::parse($joinedAt[$user->id]) : $user->created_at,
                $timezone,
            );

            return collect([$current, $current->subWeek()])
                ->filter(fn ($week) => $week->gte($requiredFrom))
                ->map(function ($week) use ($user, $current, $timezone, $timesheets, $remindedAt) {
                    $key = $user->id . '|' . $week->toDateString();
                    $timesheet = $timesheets->get($key);
                    $dueAt = TimesheetWeek::dueAt($week, $timezone);

                    return [
                        'user' => $user,
                        'week' => $week,
                        'current' => $week->eq($current),
                        'timesheet' => $timesheet,
                        'submitted' => in_array($timesheet?->status, ['submitted', 'approved'], true),
                        'due_at' => $dueAt,
                        'overdue' => $dueAt->isPast(),
                        'reminded_at' => $remindedAt->get($key),
                    ];
                });
        })->values();
    }

    /** Weeks still owed: not started, a draft, or returned and not yet resubmitted. Overdue first. */
    public static function outstanding(): Collection
    {
        return self::recentWeeks()
            ->reject(fn ($entry) => $entry['submitted'])
            // By calendar date: the same week starts at a different UTC moment in each time zone.
            ->sortBy(fn ($entry) => [$entry['overdue'] ? 0 : 1, $entry['week']->toDateString(), $entry['user']->name])
            ->values();
    }
}
