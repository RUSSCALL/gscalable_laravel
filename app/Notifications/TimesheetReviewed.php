<?php

namespace App\Notifications;

use App\Models\Timesheet;
use App\Support\TimesheetWeek;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the employee their timesheet was approved, or returned with the reason.
 */
class TimesheetReviewed extends Notification
{
    use Queueable;

    public function __construct(public Timesheet $timesheet)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(($this->returned() ? 'Timesheet returned: ' : 'Timesheet approved: ') . $this->label())
            ->greeting('Hello ' . $notifiable->name . ',')
            ->line($this->message());

        if ($this->returned()) {
            $mail->line('Reason: ' . $this->timesheet->review_note)
                ->line('Make your changes and submit it again.');
        }

        return $mail->action('Open your timesheet', $this->url());
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->returned() ? 'Timesheet returned' : 'Timesheet approved',
            'message' => $this->message() . ($this->returned() ? ' Reason: ' . $this->timesheet->review_note : ''),
            'url' => $this->url(),
            'icon' => $this->returned() ? 'bi-arrow-counterclockwise' : 'bi-check-circle',
        ];
    }

    private function returned(): bool
    {
        return $this->timesheet->status === 'returned';
    }

    private function label(): string
    {
        return TimesheetWeek::label($this->timesheet->week_start);
    }

    private function message(): string
    {
        $reviewer = $this->timesheet->reviewer->name ?? 'An approver';

        return "{$reviewer} " . ($this->returned() ? 'returned' : 'approved') . " your timesheet for {$this->label()}.";
    }

    private function url(): string
    {
        return route('timesheets.week', $this->timesheet->week_start->toDateString());
    }
}
