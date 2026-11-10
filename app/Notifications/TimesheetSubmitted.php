<?php

namespace App\Notifications;

use App\Models\Timesheet;
use App\Support\TimesheetWeek;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Bell only, so approvers' inboxes stay quiet.
 */
class TimesheetSubmitted extends Notification
{
    use Queueable;

    public function __construct(public Timesheet $timesheet)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Timesheet submitted',
            'message' => $this->timesheet->user->name . ' submitted their timesheet for ' . TimesheetWeek::label($this->timesheet->week_start)
                . ' (' . Timesheet::formatHours($this->timesheet->total_hours) . ' hrs).',
            'url' => route('approvals.timesheets.show', $this->timesheet),
            'icon' => 'bi-inbox',
        ];
    }
}
