<?php

namespace App\Notifications;

use App\Support\TimesheetWeek;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubmitTimesheetReminder extends Notification
{
    use Queueable;

    public function __construct(public CarbonImmutable $week, public CarbonImmutable $dueAt, public string $timezone)
    {
    }

    // Always both: a reminder nobody sees is no reminder.
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(($this->overdue() ? 'Overdue timesheet: ' : 'Timesheet reminder: ') . TimesheetWeek::label($this->week))
            ->greeting('Hello ' . $notifiable->name . ',')
            ->line($this->message())
            ->action('Open your timesheet', $this->url());
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->overdue() ? 'Timesheet overdue' : 'Timesheet reminder',
            'message' => $this->message(),
            'url' => $this->url(),
            'icon' => $this->overdue() ? 'bi-exclamation-triangle' : 'bi-alarm',
        ];
    }

    private function overdue(): bool
    {
        return $this->dueAt->isPast();
    }

    private function message(): string
    {
        $label = TimesheetWeek::label($this->week);
        $due = $this->dueAt->format('l, M j \a\t g:i A') . ' ' . TimesheetWeek::place($this->timezone) . ' time';

        return $this->overdue()
            ? "Your timesheet for {$label} is overdue. It was due {$due}. Please submit it as soon as you can."
            : "Your timesheet for {$label} is due {$due}.";
    }

    private function url(): string
    {
        return route('timesheets.week', $this->week->toDateString());
    }
}
