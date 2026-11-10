<?php

use Carbon\CarbonInterface;

return [

    // Used for anyone who has not picked their own zone yet.
    'default_timezone' => 'America/New_York',

    // Weeks run Monday to Sunday; this is due on the given day of that week, on the employee's clock.
    'due_day' => CarbonInterface::FRIDAY,
    'due_time' => '17:00',

    // Weeks before this Monday are never reported missing, so existing staff start clean at launch.
    'first_week' => env('TIMESHEETS_FIRST_WEEK', '2026-11-09'),

    // Automatic reminders go out at these hours on each person's own clock:
    // on the due day for the current week, and on the Monday after for last week.
    'reminder_hours' => [
        'due' => 12,
        'overdue' => 9,
    ],

    // Listed first in the time zone picker; every other zone follows.
    'common_timezones' => [
        'America/New_York' => 'US Eastern (New York)',
        'America/Chicago' => 'US Central (Chicago)',
        'America/Denver' => 'US Mountain (Denver)',
        'America/Los_Angeles' => 'US Pacific (Los Angeles)',
        'Africa/Accra' => 'Ghana (Accra)',
    ],

];
