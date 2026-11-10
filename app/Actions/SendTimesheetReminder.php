<?php

namespace App\Actions;

use App\Models\TimesheetReminder;
use App\Models\User;
use App\Notifications\SubmitTimesheetReminder;
use App\Support\TimesheetWeek;
use Carbon\CarbonImmutable;

/**
 * The one place a timesheet reminder is sent, by an approver or by the
 * hourly job, so the once-an-hour limit and the record cover both.
 */
class SendTimesheetReminder
{
    public const COOLDOWN_MINUTES = 60;

    /** False when nothing was sent: they were reminded within the hour, or already had this automatic reminder. */
    public function handle(User $user, CarbonImmutable $week, ?User $sentBy): bool
    {
        $timezone = $user->timesheetTimezone();
        $dueAt = TimesheetWeek::dueAt($week, $timezone);
        $kind = $dueAt->isPast() ? 'overdue' : 'due';
        $earlier = TimesheetReminder::where('user_id', $user->id)->where('week_start', $week->toDateString());

        if ((clone $earlier)->where('created_at', '>', now()->subMinutes(self::COOLDOWN_MINUTES))->exists()) {
            return false;
        }

        if (! $sentBy && (clone $earlier)->whereNull('sent_by')->where('kind', $kind)->exists()) {
            return false;
        }

        $user->notify(new SubmitTimesheetReminder($week, $dueAt, $timezone));

        TimesheetReminder::create([
            'user_id' => $user->id,
            'week_start' => $week->toDateString(),
            'kind' => $kind,
            'sent_by' => $sentBy?->id,
        ]);

        return true;
    }
}
