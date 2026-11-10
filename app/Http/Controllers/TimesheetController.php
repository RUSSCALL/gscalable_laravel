<?php

namespace App\Http\Controllers;

use App\Models\Timesheet;
use App\Models\User;
use App\Notifications\TimesheetSubmitted;
use App\Support\TimesheetNotices;
use App\Support\TimesheetWeek;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * A staff member's own weekly timesheets. Every lookup goes through the
 * signed-in user's relation, so no URL reaches another person's week.
 */
class TimesheetController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $timezone = $user->timesheetTimezone();
        $currentWeek = TimesheetWeek::current($timezone);

        return view('timesheets.index', [
            'timesheets' => $user->timesheets()->with('reviewer:id,name')->latest('week_start')->paginate(15),
            'notices' => TimesheetNotices::for($user),
            'currentWeek' => $currentWeek,
            'currentTimesheet' => $user->timesheets()->where('week_start', $currentWeek->toDateString())->first(),
            'dueAt' => TimesheetWeek::dueAt($currentWeek, $timezone),
            'awaitingCount' => $user->timesheets()->where('status', 'submitted')->count(),
            'timezone' => $timezone,
        ]);
    }

    public function current(Request $request)
    {
        return redirect()->route('timesheets.week', TimesheetWeek::current($request->user()->timesheetTimezone())->toDateString());
    }

    public function show(Request $request, string $week)
    {
        $user = $request->user();
        $weekStart = $this->weekStart($request, $week);

        if ($weekStart->toDateString() !== $week) {
            return redirect()->route('timesheets.week', $weekStart->toDateString());
        }

        $timezone = $user->timesheetTimezone();
        $timesheet = $user->timesheets()->with(['entries', 'activities.user:id,name', 'reviewer:id,name'])->where('week_start', $week)->first()
            ?? $user->timesheets()->make(['week_start' => $week]);
        $currentWeek = TimesheetWeek::current($timezone);

        return view('timesheets.week', [
            'timesheet' => $timesheet,
            'weekStart' => $weekStart,
            'days' => TimesheetWeek::days($weekStart),
            'hours' => $timesheet->exists ? $timesheet->hoursByDate() : [],
            'dueAt' => TimesheetWeek::dueAt($weekStart, $timezone),
            'timezone' => $timezone,
            'today' => CarbonImmutable::now($timezone)->toDateString(),
            'previousWeek' => $weekStart->subWeek()->toDateString(),
            'nextWeek' => $weekStart->lt($currentWeek) ? $weekStart->addWeek()->toDateString() : null,
            'isCurrentWeek' => $weekStart->eq($currentWeek),
        ]);
    }

    public function update(Request $request, string $week)
    {
        $user = $request->user();
        $weekStart = $this->weekStart($request, $week);
        abort_unless($weekStart->toDateString() === $week, 404);

        $timesheet = $user->timesheets()->with('entries')->firstOrNew(['week_start' => $week]);

        // Reached from a stale tab; the page itself never offers the form for these.
        if (! $timesheet->isEditable()) {
            return redirect()->route('timesheets.week', $week)->with('error', $timesheet->status === 'approved'
                ? 'This timesheet is approved and locked.'
                : 'This timesheet is already submitted. Withdraw it first to make changes.');
        }

        $validated = $request->validate([
            'action' => ['required', 'in:save,submit'],
            'hours' => ['nullable', 'array'],
            'hours.*' => ['nullable', 'numeric', 'min:0', 'max:24', 'multiple_of:0.25'],
            'employee_note' => ['nullable', 'string', 'max:1000'],
            'certify' => ['exclude_unless:action,submit', 'accepted'],
        ], [
            'hours.*.numeric' => 'Hours must be a number.',
            'hours.*.min' => 'Hours cannot be negative.',
            'hours.*.max' => 'A day can have at most 24 hours.',
            'hours.*.multiple_of' => 'Enter hours in quarter-hour steps, for example 7.5 or 7.75.',
            'certify.accepted' => 'Tick the box to certify your hours before submitting.',
        ]);

        $submitting = $validated['action'] === 'submit';
        $note = $validated['employee_note'] ?? null;

        $hours = [];
        foreach (TimesheetWeek::days($weekStart) as $offset => $day) {
            $value = (float) ($validated['hours'][$offset] ?? 0);
            if ($value > 0) {
                $hours[$day->toDateString()] = $value;
            }
        }

        if ($submitting && ! $hours && ! $note) {
            throw ValidationException::withMessages([
                'hours' => 'Enter your hours, or add a note explaining a week with no hours.',
            ]);
        }

        $changed = $timesheet->hoursByDate() != $hours || $timesheet->employee_note !== $note;

        DB::transaction(function () use ($timesheet, $user, $hours, $note, $submitting, $changed) {
            $timesheet->employee_note = $note;
            $timesheet->total_hours = array_sum($hours);
            $timesheet->timezone = $user->timesheetTimezone();

            if ($submitting) {
                $timesheet->status = 'submitted';
                $timesheet->submitted_at = $timesheet->certified_at = now();
                // A resubmission starts a fresh review; the earlier reason stays in the activity log.
                $timesheet->reviewed_by = null;
                $timesheet->reviewed_at = null;
                $timesheet->review_note = null;
            }

            $timesheet->save();

            $timesheet->entries()->delete();
            $timesheet->entries()->createMany(collect($hours)
                ->map(fn ($value, $date) => ['work_date' => $date, 'hours' => $value])
                ->values()
                ->all());

            if ($submitting || $changed) {
                $timesheet->logActivity($submitting ? 'submitted' : 'saved', $user, Timesheet::formatHours($timesheet->total_hours) . ' hrs');
            }
        });

        if ($submitting) {
            $timesheet->setRelation('user', $user);
            Notification::send(User::approvers()->whereKeyNot($user->id)->get(), new TimesheetSubmitted($timesheet));
        }

        $label = TimesheetWeek::label($weekStart);

        return $submitting
            ? redirect()->route('timesheets.index')->with('success', "Timesheet for {$label} submitted.")
            : redirect()->route('timesheets.week', $week)->with('success', 'Draft saved.');
    }

    public function withdraw(Request $request, string $week)
    {
        $timesheet = $request->user()->timesheets()->where('week_start', $week)->firstOrFail();

        if ($timesheet->status !== 'submitted') {
            return redirect()->route('timesheets.week', $week)->with('error', 'Only a submitted timesheet that has not been reviewed can be withdrawn.');
        }

        $timesheet->status = 'draft';
        $timesheet->submitted_at = null;
        $timesheet->certified_at = null;
        $timesheet->save();
        $timesheet->logActivity('withdrawn', $request->user());

        return redirect()->route('timesheets.week', $week)->with('success', 'Submission withdrawn. You can edit the timesheet again.');
    }

    public function timezone(Request $request)
    {
        return view('timesheets.timezone', ['user' => $request->user()]);
    }

    // The Monday of the requested week. Future weeks cannot be filled in yet.
    private function weekStart(Request $request, string $date): CarbonImmutable
    {
        $timezone = $request->user()->timesheetTimezone();
        $weekStart = TimesheetWeek::containing($date, $timezone);

        abort_if(! $weekStart || $weekStart->gt(TimesheetWeek::current($timezone)), 404);

        return $weekStart;
    }
}
