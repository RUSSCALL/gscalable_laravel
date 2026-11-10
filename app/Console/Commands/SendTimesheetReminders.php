<?php

namespace App\Console\Commands;

use App\Actions\SendTimesheetReminder;
use App\Support\StaffTimesheets;
use Illuminate\Console\Command;
use Throwable;

/**
 * Runs hourly; each person is reminded at the configured hour on their own
 * clock: on the due day for this week, and the Monday after for last week.
 */
class SendTimesheetReminders extends Command
{
    protected $signature = 'timesheets:send-reminders';

    protected $description = 'Remind staff whose timesheet is due today or overdue, at the right hour in their time zone';

    public function handle(SendTimesheetReminder $sendReminder): int
    {
        $hours = config('timesheets.reminder_hours');
        $sent = 0;

        foreach (StaffTimesheets::outstanding() as $entry) {
            $now = now($entry['user']->timesheetTimezone());

            $due = $entry['current'] && $now->isSameDay($entry['due_at']) && $now->hour === $hours['due'] && ! $entry['overdue'];
            $overdue = ! $entry['current'] && $now->isMonday() && $now->hour === $hours['overdue'];

            if (! $due && ! $overdue) {
                continue;
            }

            try {
                $sent += (int) $sendReminder->handle($entry['user'], $entry['week'], null);
            } catch (Throwable $e) {
                report($e);
            }
        }

        if ($sent > 0) {
            $this->info("Sent {$sent} timesheet reminder(s).");
        }

        return self::SUCCESS;
    }
}
